# PROMPT 2 — Motor del FlowMaker (core engine)

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, después de haber ejecutado y validado **Prompt 1**. Pega este archivo completo.

---

## Pre-requisitos antes de empezar

- ✅ El Prompt 1 terminó con éxito
- ✅ Las 15 migraciones se corrieron con `php artisan migrate` y la base tiene las tablas `flows`, `flow_nodes`, `flow_edges`, `flow_triggers`, `flow_executions`, `flow_execution_steps`, `microsip_*`, `bot_contact_microsip_clientes`, y `messages` con la nueva columna `channel`
- ✅ Los 14 modelos Eloquent existen y compilan
- ✅ `docs/flow-maker/00-analisis.md` está disponible

Si no se cumple algo de lo anterior, **detente y reporta** antes de generar nada.

---

## Contexto

Vas a construir el **motor de ejecución** del FlowMaker. Es código de servicio puro: nada de migraciones, nada de UI todavía. La idea es separar limpiamente cuatro responsabilidades:

| Componente | Responsabilidad |
|---|---|
| `ChannelDriver` | **Abstrae el canal**. Recibe un `MessageEnvelope` y lo entrega al usuario (WhatsApp, WebChat, etc.) |
| `MessageEnvelope` | DTO neutral: tipo, contenido, botones, lista, media. **No sabe de canales.** |
| `FlowExecutor` | Arranca y avanza ejecuciones. Toma input del usuario, dispara el siguiente nodo. |
| `FlowResolver` | Dado un nodo + contexto, decide cuál es el **siguiente nodo** (incluyendo evaluación de `condition`). |
| `FlowIntegrationService` | El **dispatcher**: dado un nodo, llama al handler correspondiente. |
| `NodeHandler` | **Una clase por tipo de nodo**. Recibe el contexto, hace lo suyo, devuelve `HandlerResult` (avanzar / pausar / esperar input / terminar). |
| `FlowExecutionTracker` | Append-only log de cada paso ejecutado. |
| `FlowInputInterpreter` | Convierte input crudo del usuario (texto, botón, lista, ubicación, media) en una estructura uniforme. |

**Decisiones de arquitectura ya tomadas:**

- **El motor es channel-agnostic.** Los handlers nunca llaman a la API de WhatsApp directamente — construyen un `MessageEnvelope` y se lo entregan al `ChannelDriver`.
- **El motor convive con el bot legacy.** El webhook prueba primero el FlowExecutor; si no hay flow activo para ese contacto, cae al `Contact::botReply()` existente.
- **Persistencia robusta.** Cada paso del flujo se guarda en `flow_execution_steps`. Si Sichat se cae a media conversación, al reiniciar puede reanudar exactamente donde estaba leyendo `flow_executions.current_node_id`.
- **Los handlers de nodos Microsip aún NO se implementan aquí** — solo los del core. Microsip viene en Prompt 5.

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees Yamii como referencia conceptual, NO copy-paste literal. La carpeta `/Yamii/app/Services/Flow/` que ya analizaste en conversación previa te muestra el patrón, pero el código que generes debe estar adaptado al stack Sichat (Laravel 10, autoloading PSR-4 de `App\Services\Flow\`, etc.).
✅ Cada archivo PHP debe declarar `namespace`, `use`s, y respetar PSR-12.
✅ Usas tipos estrictos cuando aplique (`declare(strict_types=1);` al inicio de cada archivo).
✅ Documentas con PHPDoc cada método público — tipos de parámetros, valor de retorno, qué hace en una línea.
✅ Manejas excepciones de forma consistente: los handlers lanzan `FlowHandlerException`, el `FlowExecutor` las captura y registra un step `error`.

### Lo que NO haces

❌ **No implementes handlers de Microsip todavía** (artículo_picker, mostrar_articulo, etc.). Solo los del core.
❌ **No toques migraciones ni modelos**. Si necesitas un campo extra en una tabla, anótalo y para.
❌ **No modifiques el frontend**.
❌ **No instales paquetes** salvo que `00-analisis.md` indique que faltan dependencias críticas; en ese caso reporta y detente.
❌ **No corras** `php artisan serve` ni nada similar.
❌ **No escribas tests** todavía (vienen en un prompt posterior cuando el motor esté completo).
❌ **No conectes el webhook en este prompt** — la integración con `WhatsappWebhookController` está en la Fase 6 al final, claramente delimitada.

---

## Fase 1 — Contratos y DTOs

Crea la siguiente estructura de carpetas (vacías por ahora; el autoloader las descubre por PSR-4):

```
Backend/app/Services/Flow/
├── Contracts/
├── DTOs/
├── Exceptions/
├── Handlers/
├── Drivers/        # ChannelDriver implementations
```

### 1.1 — `Backend/app/Services/Flow/Contracts/ChannelDriver.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Contracts;

use App\Models\Contact;
use App\Services\Flow\DTOs\MessageEnvelope;

interface ChannelDriver
{
    /**
     * Identificador del canal: 'whatsapp', 'webchat', etc.
     */
    public function name(): string;

    /**
     * Entrega un mensaje al usuario final por este canal.
     * Debe devolver el ID externo del mensaje (channel_message_id) si el canal lo da,
     * o un UUID generado si no.
     */
    public function send(Contact $contact, MessageEnvelope $envelope): string;

    /**
     * Indica si este canal puede manejar el tipo de envelope dado.
     * Sirve para que el motor sepa cuándo degradar (ej. interactive_list no soportado → texto plano).
     */
    public function supports(string $envelopeType): bool;
}
```

### 1.2 — `Backend/app/Services/Flow/Contracts/NodeHandler.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Contracts;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\UserInput;

interface NodeHandler
{
    /**
     * Tipo de nodo que este handler atiende. Debe coincidir con una constante FlowNode::TYPE_*.
     */
    public function type(): string;

    /**
     * Ejecuta el nodo. Recibe la ejecución actual, el nodo, y opcionalmente
     * el último input del usuario (null si el nodo se está entrando por primera vez).
     */
    public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult;
}
```

### 1.3 — `Backend/app/Services/Flow/DTOs/MessageEnvelope.php`

Clase final/inmutable. Constructor con parámetros nombrados (PHP 8). Tiene:

```php
public readonly string $type;             // 'text', 'image', 'video', 'audio', 'document', 'location_request', 'buttons', 'list'
public readonly ?string $text;            // contenido textual principal
public readonly ?string $mediaUrl;        // para tipos media
public readonly ?string $caption;         // pie de media
public readonly ?string $header;          // header de buttons/list
public readonly ?string $footer;          // footer de buttons/list
public readonly array $buttons;           // [['id' => 'btn_1', 'title' => 'Sí'], ...]
public readonly array $listSections;      // [['title' => 'Sección', 'rows' => [['id' => 'row_1', 'title' => '...', 'description' => '...']]]]
public readonly array $metadata;          // info extra (debug, audit)
```

Métodos factory estáticos:

- `MessageEnvelope::text(string $text): self`
- `MessageEnvelope::image(string $url, ?string $caption = null): self`
- `MessageEnvelope::video(string $url, ?string $caption = null): self`
- `MessageEnvelope::audio(string $url): self`
- `MessageEnvelope::document(string $url, ?string $caption = null): self`
- `MessageEnvelope::locationRequest(string $text): self`
- `MessageEnvelope::buttons(string $text, array $buttons, ?string $header = null, ?string $footer = null): self`
- `MessageEnvelope::list(string $text, array $sections, ?string $button = null, ?string $header = null, ?string $footer = null): self`

Y un constante de tipos:

```php
public const TYPE_TEXT = 'text';
public const TYPE_IMAGE = 'image';
public const TYPE_VIDEO = 'video';
public const TYPE_AUDIO = 'audio';
public const TYPE_DOCUMENT = 'document';
public const TYPE_LOCATION_REQUEST = 'location_request';
public const TYPE_BUTTONS = 'buttons';
public const TYPE_LIST = 'list';
```

### 1.4 — `Backend/app/Services/Flow/DTOs/UserInput.php`

Representa input crudo del usuario, antes o después de interpretar.

```php
public readonly string $kind;             // 'text', 'button', 'list_selection', 'location', 'image', 'audio', 'document', 'video', 'unknown'
public readonly ?string $text;            // contenido textual; en 'button' es el title visible
public readonly ?string $selectionId;     // ID de botón o row de lista
public readonly ?array $location;         // ['latitude' => float, 'longitude' => float, 'name' => ?string, 'address' => ?string]
public readonly ?string $mediaUrl;        // URL del media recibido
public readonly array $raw;               // payload original del canal, para debug
```

Constantes:

```php
public const KIND_TEXT = 'text';
public const KIND_BUTTON = 'button';
public const KIND_LIST_SELECTION = 'list_selection';
public const KIND_LOCATION = 'location';
public const KIND_IMAGE = 'image';
public const KIND_VIDEO = 'video';
public const KIND_AUDIO = 'audio';
public const KIND_DOCUMENT = 'document';
public const KIND_UNKNOWN = 'unknown';
```

### 1.5 — `Backend/app/Services/Flow/DTOs/HandlerResult.php`

Resultado que devuelve un handler tras procesar un nodo.

```php
public readonly string $action;           // 'advance', 'wait_input', 'pause_until', 'complete', 'handoff', 'cancel'
public readonly ?int $nextNodeId;         // si action=advance y el handler quiere forzar el siguiente nodo (override del resolver normal)
public readonly ?string $sourceHandle;    // para nodos con múltiples salidas: indica por qué edge se salió ('yes', 'no', 'btn_1', etc.)
public readonly ?\DateTimeInterface $pauseUntil; // si action=pause_until
public readonly array $contextPatch;      // diff a fusionar en flow_executions.context
public readonly array $cartPatch;         // diff a fusionar en flow_executions.cart
public readonly array $metadata;          // info para auditoría/debug
```

Factory estáticos:

- `HandlerResult::advance(?string $sourceHandle = null, array $contextPatch = []): self`
- `HandlerResult::waitInput(array $contextPatch = []): self`
- `HandlerResult::pauseUntil(\DateTimeInterface $until, array $contextPatch = []): self`
- `HandlerResult::complete(array $contextPatch = []): self`
- `HandlerResult::handoff(string $reason, array $contextPatch = []): self`
- `HandlerResult::cancel(string $reason, array $contextPatch = []): self`
- `HandlerResult::jump(int $nodeId, array $contextPatch = []): self` — para casos especiales donde el handler quiere brincar a un nodo específico (ej. el `microsip_articulo_picker` brincando entre sus pasos internos)

Constantes de action:

```php
public const ACTION_ADVANCE = 'advance';
public const ACTION_WAIT_INPUT = 'wait_input';
public const ACTION_PAUSE_UNTIL = 'pause_until';
public const ACTION_COMPLETE = 'complete';
public const ACTION_HANDOFF = 'handoff';
public const ACTION_CANCEL = 'cancel';
public const ACTION_JUMP = 'jump';
```

### 1.6 — `Backend/app/Services/Flow/Exceptions/FlowException.php`

Excepción base. Extiende `\RuntimeException`.

### 1.7 — `Backend/app/Services/Flow/Exceptions/FlowHandlerException.php`

Extiende `FlowException`. Constructor recibe `string $message, int $nodeId, ?\Throwable $previous = null`.

### 1.8 — `Backend/app/Services/Flow/Exceptions/NoHandlerForNodeTypeException.php`

Extiende `FlowException`. Para cuando llega un tipo de nodo sin handler registrado.

### 1.9 — `Backend/app/Services/Flow/Exceptions/InvalidFlowStructureException.php`

Extiende `FlowException`. Para flujos malformados (sin start, edges huérfanos, ciclo infinito detectado).

---

## Fase 2 — Servicios core

### 2.1 — `Backend/app/Services/Flow/FlowExecutionTracker.php`

Registra cada paso de una ejecución. Es el "log" del flujo.

Métodos públicos:

- `recordEnter(FlowExecution $execution, FlowNode $node, array $data = []): FlowExecutionStep`
- `recordSent(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope, string $channelMessageId): FlowExecutionStep`
- `recordAwaitingInput(FlowExecution $execution, FlowNode $node): FlowExecutionStep`
- `recordReceived(FlowExecution $execution, FlowNode $node, UserInput $input): FlowExecutionStep`
- `recordExit(FlowExecution $execution, FlowNode $node, ?string $sourceHandle = null): FlowExecutionStep`
- `recordConditionBranch(FlowExecution $execution, FlowNode $node, string $branchTaken, array $evaluatedContext): FlowExecutionStep`
- `recordError(FlowExecution $execution, ?FlowNode $node, \Throwable $error): FlowExecutionStep`

Internamente: cada método inserta una fila en `flow_execution_steps` y devuelve el modelo. **NO uses Eloquent observers** para esto — todo explícito desde el tracker.

### 2.2 — `Backend/app/Services/Flow/FlowResolver.php`

Dada una ejecución y el resultado del handler actual, calcula cuál es el **siguiente nodo**.

Lógica:

1. Si el `HandlerResult` trae `nextNodeId` (action = `jump` o `advance` con override) → ese nodo.
2. Si el nodo actual tiene **un solo** edge saliente sin `source_handle` → ese nodo.
3. Si tiene múltiples edges saliendo:
   - Buscar el edge cuyo `source_handle` coincida con el `sourceHandle` del HandlerResult.
   - Si no hay match exacto, buscar uno con `source_handle = 'default'`.
   - Si tampoco, usar el de menor `order`.
4. Si el nodo actual es de tipo `condition`, el handler ya habrá puesto el `sourceHandle` en el HandlerResult (`'yes'` o `'no'`).
5. Si no hay siguiente nodo, devolver `null` (significa fin de flujo).

Método público:

```php
public function resolveNext(FlowExecution $execution, FlowNode $currentNode, HandlerResult $result): ?FlowNode
```

Y un método auxiliar:

```php
public function evaluateCondition(array $payload, array $context): bool
```

Operadores que debe soportar (mismos que Yamii):

- `equals`, `not_equals`
- `contains`, `not_contains`
- `starts_with`, `ends_with`
- `greater_than`, `less_than`, `greater_or_equal`, `less_or_equal`
- `is_empty`, `is_not_empty`
- `in_list`, `not_in_list`
- `regex_match`

El `payload` del nodo `condition` tiene esta estructura:

```json
{
    "operator": "contains",
    "left": "{{context.last_input}}",
    "right": "factura"
}
```

Donde `{{context.foo}}` se resuelve contra `$execution->context`, `{{cart.total}}` contra `$execution->cart`, y valores literales se dejan tal cual.

### 2.3 — `Backend/app/Services/Flow/FlowInputInterpreter.php`

Convierte el webhook crudo del canal (WhatsApp o WebChat) en un `UserInput`.

Para WhatsApp (basado en Cloud API):

- Mensaje de texto → `UserInput(kind='text', text=mensaje.body)`
- Click de botón → `UserInput(kind='button', text=button.title, selectionId=button.payload)`
- Selección de lista → `UserInput(kind='list_selection', text=row.title, selectionId=row.id)`
- Ubicación → `UserInput(kind='location', location=['latitude'=>..., 'longitude'=>...])`
- Imagen/video/audio/documento → `UserInput(kind='image'|..., mediaUrl=...)` (la URL se obtiene resolviendo el `media_id` con la API de WhatsApp, lo cual ya está en el `WhatsappController` existente — **reusa** ese método, no lo reimplementes)

Para WebChat (estructura simple, la definiremos formalmente en Prompt 9 — aquí solo deja el método público con un placeholder que lance excepción `not_implemented_yet` si lo llaman):

```php
public function fromWhatsapp(array $rawMessage): UserInput
public function fromWebchat(array $rawMessage): UserInput // throw new \RuntimeException('webchat interpreter — implementar en Prompt 9');
```

### 2.4 — `Backend/app/Services/Flow/FlowIntegrationService.php`

El **dispatcher** central. Mantiene un registro de handlers por tipo y los invoca.

```php
class FlowIntegrationService
{
    /** @var array<string, NodeHandler> */
    private array $handlers = [];

    public function registerHandler(NodeHandler $handler): void
    {
        $this->handlers[$handler->type()] = $handler;
    }

    public function dispatch(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        $handler = $this->handlers[$node->type] ?? null;
        if (!$handler) {
            throw new NoHandlerForNodeTypeException("No handler registered for type: {$node->type}");
        }
        return $handler->handle($execution, $node, $input);
    }

    public function hasHandler(string $type): bool
    {
        return isset($this->handlers[$type]);
    }

    public function registeredTypes(): array
    {
        return array_keys($this->handlers);
    }
}
```

El registro de handlers se hace en un **Service Provider** (ver Fase 5).

### 2.5 — `Backend/app/Services/Flow/FlowExecutor.php`

El cerebro. Tiene dos métodos públicos principales:

#### `start(int $flowId, Contact $contact, string $channel): FlowExecution`

1. Carga el flow.
2. Verifica que el flow está `is_active` y que tiene un nodo `start`.
3. Crea un `FlowExecution` con `status = active`, `current_node_id = start.id`, `channel = $channel`, `context = []`.
4. Llama a `advanceFrom($execution, $startNode, null)` para que el motor ejecute el primer paso.

#### `continueWith(FlowExecution $execution, UserInput $input): FlowExecution`

1. Si la ejecución no está `active` ni `awaiting_input`, lanza excepción.
2. Carga el nodo actual.
3. Llama a `advanceFrom($execution, $currentNode, $input)`.

#### `advanceFrom(FlowExecution $execution, FlowNode $node, ?UserInput $input): FlowExecution` (privado)

Loop:

```
repetir hasta que el HandlerResult diga 'wait_input', 'pause_until', 'complete', 'handoff' o 'cancel':
  1. tracker->recordEnter(node) (solo si no estábamos esperando input en ese nodo)
  2. result = integration->dispatch(execution, node, input)
  3. fusionar result.contextPatch en execution.context
  4. fusionar result.cartPatch en execution.cart
  5. guardar execution
  6. según action:
     - advance: siguiente = resolver->resolveNext(); si null → completar; si no → node = siguiente; input = null; loop
     - jump: node = FlowNode::find(result.nextNodeId); input = null; loop
     - wait_input: tracker->recordAwaitingInput(); execution.status = 'awaiting_input'; guardar; SALIR
     - pause_until: execution.status = 'paused'; execution.paused_until = result.pauseUntil; guardar; SALIR
     - complete: execution.status = 'completed'; tracker->recordExit; guardar; SALIR
     - handoff: execution.status = 'handoff'; tracker->recordExit; guardar; SALIR
     - cancel: execution.status = 'cancelled'; tracker->recordExit; guardar; SALIR
  7. input = null (input solo se usa en el primer ciclo del loop)

manejo de excepciones:
  catch FlowHandlerException → tracker->recordError; execution.status = 'failed'; execution.error_message = ...; guardar; rethrow
```

Protección: contador de iteraciones del loop. Si supera 100 sin pausa, lanzar `InvalidFlowStructureException("possible infinite loop")`. Esto detecta flujos mal diseñados.

### 2.6 — `Backend/app/Services/Flow/FlowResumeService.php`

Servicio para reanudar ejecuciones pausadas (nodo `delay`). Lo usaremos desde un job programado.

```php
public function resumeDueExecutions(): int
{
    // SELECT * FROM flow_executions WHERE status = 'paused' AND paused_until <= NOW()
    // por cada uno: cambiar status a 'active' y llamar a FlowExecutor->continueWith(execution, UserInput vacío synthético)
    // devolver número de ejecuciones reanudadas
}
```

> El job que lo invoca cada minuto se crea en otro prompt — aquí solo el servicio.

### 2.7 — `Backend/app/Services/Flow/FlowDispatcher.php`

Entry-point único desde fuera (webhook, web chat, agente humano). Encapsula la decisión "¿iniciar nuevo flow o continuar uno existente?".

```php
class FlowDispatcher
{
    public function __construct(
        private FlowExecutor $executor,
        private FlowInputInterpreter $interpreter,
    ) {}

    /**
     * Punto de entrada cuando llega un mensaje del usuario.
     * Devuelve true si el flujo manejó el mensaje, false si no había flow activo
     * y el llamador debe usar el fallback legacy.
     */
    public function handleIncomingMessage(Contact $contact, UserInput $input, string $channel): bool
    {
        // 1. Hay flow_execution active|awaiting_input para este contact?
        //    SÍ → executor->continueWith() y return true
        // 2. NO → buscar un FlowTrigger que matchee:
        //    - trigger_type='first_contact' siempre matchea
        //    - trigger_type='keyword' compara texto del input con trigger_data.keywords
        //    Ordenar por priority ASC y tomar el primero activo.
        // 3. Si hay match → executor->start(matched_flow_id, contact, channel) y return true
        // 4. Si no → return false (el caller usa Contact::botReply() legacy)
    }
}
```

---

## Fase 3 — Handlers del core

Crea una **clase por cada uno** de estos tipos en `Backend/app/Services/Flow/Handlers/`. Todas extienden una clase base abstracta `BaseNodeHandler`.

### 3.1 — `BaseNodeHandler.php` (abstract)

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers;

use App\Services\Flow\Contracts\NodeHandler;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\FlowExecutionTracker;

abstract class BaseNodeHandler implements NodeHandler
{
    public function __construct(
        protected ChannelDriverRegistry $drivers,
        protected FlowExecutionTracker $tracker,
    ) {}

    protected function driverFor(string $channel): ChannelDriver
    {
        return $this->drivers->get($channel);
    }

    /**
     * Sustituye placeholders {{context.x}} y {{cart.y}} en un string.
     */
    protected function interpolate(string $template, FlowExecution $execution): string
    {
        $context = $execution->context ?? [];
        $cart = $execution->cart ?? [];

        return preg_replace_callback('/\{\{\s*(context|cart)\.([\w\.]+)\s*\}\}/', function ($matches) use ($context, $cart) {
            $source = $matches[1] === 'context' ? $context : $cart;
            return data_get($source, $matches[2], '');
        }, $template);
    }
}
```

### 3.2 — Handlers concretos a crear

Para cada uno escribe el archivo completo con la lógica indicada. **NO uses placeholders ni TODOs en estos archivos** — son código de producción.

| Archivo | Tipo | Lógica |
|---|---|---|
| `StartNodeHandler.php` | `start` | Solo devuelve `HandlerResult::advance()` |
| `EndNodeHandler.php` | `end` | Devuelve `HandlerResult::complete()` |
| `MessageNodeHandler.php` | `message` | Interpola `payload['text']`, construye `MessageEnvelope::text()`, envía por el driver del canal, registra `recordSent`, devuelve `HandlerResult::advance()` |
| `ImageNodeHandler.php` | `image` | Usa `payload['media_url']` (o `node->media_url`) y `payload['caption']`. `MessageEnvelope::image()`. Igual patrón. |
| `VideoNodeHandler.php` | `video` | Análogo a image |
| `AudioNodeHandler.php` | `audio` | Análogo, sin caption |
| `DocumentNodeHandler.php` | `document` | Análogo a image |
| `LocationRequestNodeHandler.php` | `location_request` | Envía mensaje pidiendo ubicación, devuelve `wait_input` |
| `InteractiveButtonsNodeHandler.php` | `interactive_buttons` | Envía `MessageEnvelope::buttons()` con los botones del payload, devuelve `wait_input` |
| `InteractiveListNodeHandler.php` | `interactive_list` | Análogo con `MessageEnvelope::list()`, devuelve `wait_input` |
| `ConditionNodeHandler.php` | `condition` | Usa `FlowResolver::evaluateCondition()`. Devuelve `advance` con `sourceHandle='yes'` o `'no'`. Llama a `tracker->recordConditionBranch()`. **Inyecta FlowResolver en el constructor.** |
| `WaitInputNodeHandler.php` | `wait_input` | Si `$input === null`: envía el mensaje del payload (si lo tiene) y devuelve `wait_input`. Si `$input !== null`: guarda input en `context['last_input']` y `context[payload.variable_name]` (si está definido), devuelve `advance`. |
| `DelayNodeHandler.php` | `delay` | Calcula `paused_until = now() + payload['seconds']`, devuelve `HandlerResult::pauseUntil()` |
| `HandoffHumanNodeHandler.php` | `handoff_human` | Envía mensaje de "te conecto con un agente", marca `Contact::is_bot = false` (si existe esa columna — VERIFICAR del 00-analisis), devuelve `HandlerResult::handoff()` |
| `CancelProcessNodeHandler.php` | `cancel_process` | Envía mensaje del payload si lo hay, devuelve `HandlerResult::cancel('user_or_node_cancelled')` |

**Para los handlers de IA (`ai_message`, `ai_collect`, `ai_classify`) y `survey`:** crea los archivos pero con la implementación stub:

```php
public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
{
    throw new FlowHandlerException(
        'Handler ai_message no implementado todavía (viene en prompt posterior con DeepSeek)',
        $node->id
    );
}
```

(Análogo para los demás stubs.) Esto deja el motor completo y solo bloquea cuando intentas USAR ese tipo de nodo, no cuando arrancas el sistema.

---

## Fase 4 — ChannelDriverRegistry y WhatsAppDriver placeholder

### 4.1 — `Backend/app/Services/Flow/Drivers/ChannelDriverRegistry.php`

```php
class ChannelDriverRegistry
{
    /** @var array<string, ChannelDriver> */
    private array $drivers = [];

    public function register(ChannelDriver $driver): void
    {
        $this->drivers[$driver->name()] = $driver;
    }

    public function get(string $channel): ChannelDriver
    {
        if (!isset($this->drivers[$channel])) {
            throw new \RuntimeException("No channel driver registered for: {$channel}");
        }
        return $this->drivers[$channel];
    }

    public function has(string $channel): bool
    {
        return isset($this->drivers[$channel]);
    }
}
```

### 4.2 — `Backend/app/Services/Flow/Drivers/WhatsAppDriver.php`

**Placeholder funcional, NO la implementación final** — la implementación va en Prompt 3.

```php
class WhatsAppDriver implements ChannelDriver
{
    public function name(): string { return 'whatsapp'; }

    public function supports(string $envelopeType): bool
    {
        return in_array($envelopeType, [
            MessageEnvelope::TYPE_TEXT,
            MessageEnvelope::TYPE_IMAGE,
            MessageEnvelope::TYPE_VIDEO,
            MessageEnvelope::TYPE_AUDIO,
            MessageEnvelope::TYPE_DOCUMENT,
            MessageEnvelope::TYPE_LOCATION_REQUEST,
            MessageEnvelope::TYPE_BUTTONS,
            MessageEnvelope::TYPE_LIST,
        ], true);
    }

    public function send(Contact $contact, MessageEnvelope $envelope): string
    {
        throw new \RuntimeException('WhatsAppDriver::send — la implementación se completa en Prompt 3');
    }
}
```

> Por qué dejar placeholder: para que el motor compile y los providers funcionen. La integración real con `HelpersChatController`/`WhatsappController` la hacemos en el siguiente prompt con cuidado.

---

## Fase 5 — Service Provider

Crea `Backend/app/Providers/FlowMakerServiceProvider.php`:

```php
class FlowMakerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Singletons
        $this->app->singleton(ChannelDriverRegistry::class);
        $this->app->singleton(FlowIntegrationService::class);
        $this->app->singleton(FlowExecutionTracker::class);
        $this->app->singleton(FlowResolver::class);
        $this->app->singleton(FlowInputInterpreter::class);
        $this->app->singleton(FlowExecutor::class);
        $this->app->singleton(FlowDispatcher::class);
        $this->app->singleton(FlowResumeService::class);
    }

    public function boot(): void
    {
        // Registrar drivers
        $registry = $this->app->make(ChannelDriverRegistry::class);
        $registry->register($this->app->make(WhatsAppDriver::class));

        // Registrar handlers del core
        $integration = $this->app->make(FlowIntegrationService::class);
        $handlers = [
            StartNodeHandler::class,
            EndNodeHandler::class,
            MessageNodeHandler::class,
            ImageNodeHandler::class,
            VideoNodeHandler::class,
            AudioNodeHandler::class,
            DocumentNodeHandler::class,
            LocationRequestNodeHandler::class,
            InteractiveButtonsNodeHandler::class,
            InteractiveListNodeHandler::class,
            ConditionNodeHandler::class,
            WaitInputNodeHandler::class,
            DelayNodeHandler::class,
            HandoffHumanNodeHandler::class,
            CancelProcessNodeHandler::class,
            // Stubs (lanzan excepción si se usan):
            AiMessageNodeHandler::class,
            AiCollectNodeHandler::class,
            AiClassifyNodeHandler::class,
            SurveyNodeHandler::class,
        ];
        foreach ($handlers as $handlerClass) {
            $integration->registerHandler($this->app->make($handlerClass));
        }
    }
}
```

Agrégalo a `Backend/config/app.php` en el array `providers`. **Solo agrega esa línea**, no toques nada más del archivo.

---

## Fase 6 — Integración con el webhook (con cuidado)

Esta es la única parte del prompt que toca código existente. Lee primero el archivo `Backend/app/Http/Controllers/WhatsappWebhookController.php` completo y encuentra dónde se llama actualmente a `Contact::botReply()` (o equivalente, según `00-analisis.md`).

El cambio es: **antes** de llamar al bot legacy, intentar el `FlowDispatcher`. Si devuelve `true`, no llamar al legacy. Si devuelve `false`, dejar el comportamiento actual intacto.

Estructura del cambio (pseudocódigo — adapta a la realidad del archivo):

```php
use App\Services\Flow\FlowDispatcher;
use App\Services\Flow\FlowInputInterpreter;

// Dentro del método que procesa el mensaje entrante, justo antes de la llamada actual a botReply():
$dispatcher = app(FlowDispatcher::class);
$interpreter = app(FlowInputInterpreter::class);

$userInput = $interpreter->fromWhatsapp($rawMessage); // $rawMessage es el array crudo del webhook
$handledByFlow = $dispatcher->handleIncomingMessage($contact, $userInput, 'whatsapp');

if (!$handledByFlow) {
    // Comportamiento existente intacto:
    // ... la llamada a Contact::botReply() o equivalente que ya estaba ...
}
```

**Importante:**

- No toques NADA más del controlador. Solo agrega el `use`, el bloque `$dispatcher`, y envuelve el call al legacy en el `if`.
- Si el método tiene mucho código antes de llegar al bot legacy, **no muevas ese código**. La integración va exactamente donde estaba el bot legacy.
- Si el archivo tiene un método nuevo que se llama explícitamente para responder (no inline), envuelve esa llamada con el mismo patrón.

---

## Fase 7 — Verificación

Cuando todo esté generado, valida así:

```bash
# Sintaxis
cd Backend
find app/Services/Flow -name "*.php" -exec php -l {} \;

# Que aparezca en autoload
composer dump-autoload

# Que el provider registre todo sin errores
php artisan about | grep -i flow || true

# Que los servicios se puedan resolver del contenedor (NO ejecuta nada de negocio)
php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$integration = \$app->make(App\Services\Flow\FlowIntegrationService::class);
echo 'Handlers registrados: ' . count(\$integration->registeredTypes()) . PHP_EOL;
echo implode(', ', \$integration->registeredTypes()) . PHP_EOL;
"
```

Lo último debería listar **19 tipos** (los 15 implementados + los 4 stubs de IA/survey).

---

## Salida final esperada

Cuando termines:

```
✅ Prompt 2 completado

Estructura creada en Backend/app/Services/Flow/:
- Contracts/ (2 interfaces)
- DTOs/ (3 clases: MessageEnvelope, UserInput, HandlerResult)
- Exceptions/ (4 clases)
- Drivers/ (registry + WhatsAppDriver placeholder)
- Handlers/ (1 abstract + 19 handlers; 15 implementados, 4 stubs)
- Servicios (7): FlowExecutor, FlowResolver, FlowInputInterpreter, FlowIntegrationService, FlowExecutionTracker, FlowResumeService, FlowDispatcher

Service Provider registrado: FlowMakerServiceProvider
Handlers registrados en contenedor: 19/19
Webhook integrado en: [archivo:método donde se hizo el cambio]

Verificación PHP -l: todos los archivos sin errores de sintaxis
Verificación contenedor: integration->registeredTypes() devuelve 19 tipos

Hallazgos durante el trabajo:
- [...]
- ninguno

Pendientes que NO se implementaron en este prompt (por diseño):
- WhatsAppDriver::send (Prompt 3)
- WebChatDriver completo (Prompt 9)
- Handlers Microsip (Prompt 5)
- Handlers IA (prompt posterior con DeepSeek)
- Job programado para FlowResumeService (prompt posterior)
- Editor visual Vue Flow (Prompts 6-8)
```
