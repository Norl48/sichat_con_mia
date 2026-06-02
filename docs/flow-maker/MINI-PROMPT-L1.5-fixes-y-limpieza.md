# MINI-PROMPT L1.5 — Fixes Bug A/B del web chat + (incluye L1 original)

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace `Sichat-vue`. Este prompt:
> 1. Arregla los 2 bugs encontrados en el diagnóstico del web chat (Bug A: validación de interactive_buttons sin text, Bug B: dispatcher colapsa errores en silencio)
> 2. Incluye todas las tareas del Mini-Prompt L1 original (limpieza pre-producción)
>
> Se ejecuta de un tiro. Después de esto, Sichat queda pre-production-ready a falta solo de Prompt 5 (handlers Microsip reales).

---

## Pre-requisitos

- ✅ Prompts 1-8 + 9a + 9b completados
- ✅ Diagnóstico previo identificó:
  - Bug A: `flow_nodes` puede guardarse con payload incompleto (interactive_buttons sin text)
  - Bug B: `FlowDispatcher::handleIncomingMessage()` captura Throwable y devuelve false, ocultando errores reales

---

## REGLAS CRÍTICAS

✅ Cambios pequeños, focalizados.
✅ Cada fix validado individualmente.
✅ No tocar lógica fuera del scope.

❌ No instalar paquetes.
❌ No reescribir handlers existentes.

---

## Fase A — Bug A: validación de payload en interactive_buttons y interactive_list

**Problema:** El editor permite guardar nodos `interactive_buttons` con `payload.text = null` o vacío. Cuando el motor llega a ese nodo, el handler lanza `FlowHandlerException` y la ejecución falla en silencio.

**Solución:** Validar en backend al guardar el flow + alertar en frontend antes de permitir guardar.

### A.1 — Validación backend

Edita `Backend/app/Http/Controllers/Admin/FlowBuilderController.php`. Encuentra el método `update()` (o el método que recibe los nodos del editor — probablemente `update`, `store`, o `save`).

Antes de persistir nodos, validar payload por tipo:

```php
use App\Services\Flow\Validation\NodePayloadValidator;

// Dentro del método update / save / store, antes de persistir nodos:
$errors = NodePayloadValidator::validateNodes($validated['nodes'] ?? []);
if (!empty($errors)) {
    return response()->json([
        'message' => 'Hay nodos con configuración incompleta',
        'errors' => $errors,
    ], 422);
}
```

Crea `Backend/app/Services/Flow/Validation/NodePayloadValidator.php`:

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Validation;

class NodePayloadValidator
{
    /**
     * Valida una lista de nodos. Devuelve array de errores por client_id (o índice).
     */
    public static function validateNodes(array $nodes): array
    {
        $errors = [];
        foreach ($nodes as $i => $node) {
            $type = $node['type'] ?? null;
            $payload = $node['payload'] ?? [];
            $label = $node['label'] ?? $node['client_id'] ?? "Nodo #{$i}";

            $nodeErrors = self::validateByType($type, $payload, $label);
            if (!empty($nodeErrors)) {
                $errors[] = [
                    'node_id' => $node['client_id'] ?? $node['id'] ?? "index:{$i}",
                    'label' => $label,
                    'type' => $type,
                    'messages' => $nodeErrors,
                ];
            }
        }
        return $errors;
    }

    private static function validateByType(?string $type, array $payload, string $label): array
    {
        $errors = [];
        switch ($type) {
            case 'message':
            case 'text':
                if (empty($payload['text']) || !is_string($payload['text'])) {
                    $errors[] = 'El nodo de texto requiere un mensaje.';
                }
                break;

            case 'interactive_buttons':
                if (empty($payload['text']) || !is_string($payload['text'])) {
                    $errors[] = 'Los botones interactivos requieren texto del mensaje.';
                }
                $buttons = $payload['buttons'] ?? [];
                if (!is_array($buttons) || count($buttons) === 0) {
                    $errors[] = 'Los botones interactivos requieren al menos 1 botón.';
                } else {
                    foreach ($buttons as $j => $btn) {
                        if (empty($btn['id']) || empty($btn['title'])) {
                            $errors[] = "Botón #" . ($j + 1) . ": ID y título son obligatorios.";
                        }
                    }
                    // IDs únicos
                    $ids = array_column($buttons, 'id');
                    if (count($ids) !== count(array_unique($ids))) {
                        $errors[] = 'Los IDs de botones deben ser únicos.';
                    }
                    if (count($buttons) > 3) {
                        $errors[] = 'WhatsApp permite máximo 3 botones (tienes ' . count($buttons) . ').';
                    }
                }
                break;

            case 'interactive_list':
                if (empty($payload['text']) || !is_string($payload['text'])) {
                    $errors[] = 'La lista interactiva requiere texto del mensaje.';
                }
                if (empty($payload['list_button']) || !is_string($payload['list_button'])) {
                    $errors[] = 'La lista interactiva requiere texto del botón principal.';
                }
                $sections = $payload['sections'] ?? $payload['list_sections'] ?? [];
                if (!is_array($sections) || count($sections) === 0) {
                    $errors[] = 'La lista requiere al menos 1 sección.';
                } else {
                    $allRowIds = [];
                    foreach ($sections as $sIdx => $sec) {
                        $rows = $sec['rows'] ?? [];
                        if (count($rows) === 0) {
                            $errors[] = "La sección " . ($sIdx + 1) . " no tiene filas.";
                        }
                        foreach ($rows as $rIdx => $row) {
                            if (empty($row['id']) || empty($row['title'])) {
                                $errors[] = "Fila en sección " . ($sIdx + 1) . " #" . ($rIdx + 1) . ": ID y título son obligatorios.";
                            } elseif (in_array($row['id'], $allRowIds, true)) {
                                $errors[] = "ID '{$row['id']}' duplicado en lista.";
                            } else {
                                $allRowIds[] = $row['id'];
                            }
                        }
                    }
                }
                break;

            case 'image':
            case 'video':
            case 'audio':
            case 'document':
                if (empty($payload['media_url']) || !is_string($payload['media_url'])) {
                    $errors[] = "El nodo {$type} requiere una URL de media.";
                }
                break;

            // Otros tipos: agregar validaciones según necesidad
        }
        return $errors;
    }
}
```

### A.2 — UI: mostrar errores de validación

En `Frontend/src/views/Admin/FlowBuilder/FlowEditor.vue` (o donde se invoca el save), capturar la respuesta 422 y mostrar los errores en un diálogo:

```javascript
async function onSave() {
    saving.value = true;
    try {
        await FlowBuilderService.updateFlow(store.currentFlow.id, store.getFlowPayload());
        store.markAsClean();
        snackbar.show('Cambios guardados', 'success');
    } catch (e) {
        if (e.response?.status === 422 && e.response?.data?.errors) {
            validationErrors.value = e.response.data.errors;
            validationDialog.value = true;
        } else {
            snackbar.show('Error al guardar: ' + (e.response?.data?.message || e.message), 'error');
        }
    } finally {
        saving.value = false;
    }
}
```

Y un diálogo simple:

```vue
<v-dialog v-model="validationDialog" max-width="600">
  <v-card>
    <v-card-title>
      <v-icon icon="mdi-alert-circle" color="error" class="mr-2" />
      Configuración incompleta
    </v-card-title>
    <v-card-text>
      <p class="text-body-2 mb-3">
        Hay nodos que requieren completar su configuración antes de guardar:
      </p>
      <v-list density="compact">
        <v-list-item v-for="err in validationErrors" :key="err.node_id">
          <v-list-item-title class="font-weight-medium">
            {{ err.label }} <v-chip size="x-small" class="ml-1">{{ err.type }}</v-chip>
          </v-list-item-title>
          <v-list-item-subtitle>
            <ul class="ml-4">
              <li v-for="(msg, i) in err.messages" :key="i" class="text-error">{{ msg }}</li>
            </ul>
          </v-list-item-subtitle>
        </v-list-item>
      </v-list>
    </v-card-text>
    <v-card-actions>
      <v-spacer />
      <v-btn color="primary" @click="validationDialog = false">Entendido</v-btn>
    </v-card-actions>
  </v-card>
</v-dialog>
```

---

## Fase B — Bug B: distinguir errores reales del dispatcher

**Problema:** `FlowDispatcher::handleIncomingMessage()` envuelve todo en try/catch y devuelve false en cualquier error, colapsando "no hubo match" con "el flow tronó".

**Solución:** Cambiar el contrato del método para devolver un DTO o un código de resultado, NO solo un boolean. Si falla durante ejecución, el `FlowExecution` ya queda con status `failed` y `error_message` — usar eso.

### B.1 — Cambiar el return type

Edita `Backend/app/Services/Flow/FlowDispatcher.php`:

```php
use App\Services\Flow\DTOs\DispatchResult;

class FlowDispatcher
{
    // ...

    public function handleIncomingMessage(Contact $contact, UserInput $input, string $channel): DispatchResult
    {
        try {
            $active = FlowExecution::query()
                ->where('contact_id', $contact->id)
                ->whereIn('status', [FlowExecution::STATUS_ACTIVE, FlowExecution::STATUS_AWAITING_INPUT])
                ->orderByDesc('id')
                ->first();

            if ($active !== null) {
                $this->executor->continueWith($active, $input);
                return DispatchResult::continued($active->id);
            }

            $flowId = $this->findTriggeredFlowId($contact, $input);
            if ($flowId === null) {
                return DispatchResult::noMatch();
            }

            $execution = $this->executor->start($flowId, $contact, $channel);
            return DispatchResult::started($execution->id);

        } catch (\Throwable $e) {
            Log::error('FlowDispatcher::handleIncomingMessage failed', [
                'contact_id' => $contact->id,
                'channel' => $channel,
                'error' => $e->getMessage(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 1500),
            ]);
            return DispatchResult::failed($e->getMessage());
        }
    }
}
```

### B.2 — DTO `DispatchResult`

Crea `Backend/app/Services/Flow/DTOs/DispatchResult.php`:

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\DTOs;

class DispatchResult
{
    public const STATUS_STARTED = 'started';
    public const STATUS_CONTINUED = 'continued';
    public const STATUS_NO_MATCH = 'no_match';
    public const STATUS_FAILED = 'failed';

    public function __construct(
        public readonly string $status,
        public readonly ?int $executionId = null,
        public readonly ?string $errorMessage = null,
    ) {}

    public static function started(int $execId): self
    {
        return new self(self::STATUS_STARTED, $execId);
    }

    public static function continued(int $execId): self
    {
        return new self(self::STATUS_CONTINUED, $execId);
    }

    public static function noMatch(): self
    {
        return new self(self::STATUS_NO_MATCH);
    }

    public static function failed(string $errorMessage): self
    {
        return new self(self::STATUS_FAILED, null, $errorMessage);
    }

    public function wasHandled(): bool
    {
        return in_array($this->status, [self::STATUS_STARTED, self::STATUS_CONTINUED], true);
    }
}
```

### B.3 — Actualizar callers

Buscar todos los lugares donde se llama `$dispatcher->handleIncomingMessage(...)` y adaptar:

```bash
grep -rn "handleIncomingMessage" Backend/app/
```

Probables ubicaciones:
- `Backend/app/Http/Controllers/PublicApi/WebChatController.php::message()`
- `Backend/app/Http/Controllers/Api/WhatsappWebhookController.php` o similar

En cada caller, cambiar:

```php
// ANTES:
$handled = $dispatcher->handleIncomingMessage($contact, $userInput, 'webchat');
return response()->json([
    'received' => true,
    'handled_by_flow' => $handled,
    'message_id' => $inMessage->channel_message_id,
]);

// DESPUÉS:
$result = $dispatcher->handleIncomingMessage($contact, $userInput, 'webchat');
return response()->json([
    'received' => true,
    'handled_by_flow' => $result->wasHandled(),
    'dispatch_status' => $result->status,
    'execution_id' => $result->executionId,
    'error' => $result->errorMessage,
    'message_id' => $inMessage->channel_message_id,
]);
```

Para el WhatsApp webhook, mantener el comportamiento legacy actual (si antes seguía a `botReply()` cuando `handled === false`, ahora seguir cuando `!$result->wasHandled()`).

---

## Fase C — Mini-Prompt L1 original (limpieza pre-producción)

Las tareas originales del L1:

### C.1 — Comando cleanup:simulation-contacts

Crea `Backend/app/Console/Commands/CleanupSimulationContacts.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Flow\FlowExecution;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupSimulationContacts extends Command
{
    protected $signature = 'cleanup:simulation-contacts
                            {--hours=24 : Borrar contactos sim_* más viejos que N horas}
                            {--dry-run : Solo mostrar lo que borraría sin tocar nada}';

    protected $description = 'Limpia contactos virtuales de simulación que ya no se usan';

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $dryRun = $this->option('dry-run');
        $cutoff = now()->subHours($hours);

        $query = Contact::where('phone', 'like', 'sim_%')
            ->where('created_at', '<', $cutoff);

        $count = $query->count();
        $this->info("Encontrados {$count} contactos sim_* creados antes de {$cutoff->toDateTimeString()}");

        if ($count === 0) return self::SUCCESS;

        if ($dryRun) {
            $this->table(['ID', 'Phone', 'Created'],
                $query->take(10)->get(['id', 'phone', 'created_at'])->toArray());
            $this->warn("Dry-run, no se borró nada.");
            return self::SUCCESS;
        }

        DB::transaction(function () use ($query) {
            $contactIds = $query->pluck('id')->all();
            $executionIds = FlowExecution::whereIn('contact_id', $contactIds)
                ->where('is_simulation', true)
                ->pluck('id')->all();
            DB::table('flow_execution_steps')->whereIn('flow_execution_id', $executionIds)->delete();
            FlowExecution::whereIn('id', $executionIds)->delete();
            Contact::whereIn('id', $contactIds)->delete();
        });

        $this->info("✅ Borrados {$count} contactos sim_* + sus ejecuciones de simulación");
        return self::SUCCESS;
    }
}
```

Schedule en `Backend/app/Console/Kernel.php`:

```php
$schedule->command('cleanup:simulation-contacts --hours=24')
    ->daily()->at('03:00')->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/cleanup-sim.log'));
```

Modificar `FlowSimulationService::reset()` para borrar también el Contact sim_:

```php
public function reset(int $executionId): void
{
    $execution = FlowExecution::where('is_simulation', true)->with('contact')->find($executionId);
    if (!$execution) return;

    DB::transaction(function () use ($execution) {
        $execution->steps()->delete();
        $contactId = $execution->contact_id;
        $contact = $execution->contact;
        $execution->delete();

        if ($contact && str_starts_with($contact->phone ?? '', 'sim_')) {
            $hasOther = FlowExecution::where('contact_id', $contactId)->exists();
            if (!$hasOther) $contact->delete();
        }
    });
}
```

### C.2 — Mocks IA en simulación

Modificar `AiMessageNodeHandler`, `AiCollectNodeHandler`, `AiClassifyNodeHandler`, `SurveyNodeHandler` para que en simulación respondan mock en lugar de lanzar excepción.

Para `AiMessageNodeHandler`:
```php
public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
{
    if ($execution->is_simulation) {
        $promptHint = $node->payload['prompt'] ?? 'sin prompt';
        $envelope = MessageEnvelope::text("[MOCK IA] Respuesta simulada para: " . mb_substr($promptHint, 0, 80));
        $this->sendOrFail($execution, $node, $envelope);
        return HandlerResult::advance();
    }
    throw new FlowHandlerException('Handler ai_message no implementado (DeepSeek vendrá en futuro)', $node->id);
}
```

Análogo para los otros 3.

### C.3 — UX puente caído en simulación modo Real

Capturar `MicrosipBridgeUnavailableException` (si existe) en `FlowSimulationService::continueWith()`:

```php
public function continueWith(int $executionId, array $rawInput): array
{
    $execution = FlowExecution::where('is_simulation', true)->findOrFail($executionId);
    $userInput = $this->buildUserInputFromSimulation($rawInput);

    try {
        $this->executor->continueWith($execution, $userInput);
    } catch (\Throwable $e) {
        $isMicrosipDown = method_exists($e, 'getCode') && str_contains(strtolower($e->getMessage()), 'microsip');
        app(FlowExecutionTracker::class)->recordError($execution, null, $e);
        $execution->update([
            'status' => 'failed',
            'error_message' => $e->getMessage(),
            'last_failure_kind' => $isMicrosipDown ? 'microsip_unavailable' : 'handler_error',
        ]);
    }

    return $this->buildSnapshot($execution->fresh());
}
```

(Si la columna `last_failure_kind` no existe, se omite la línea; o crear migración mínima para agregarla.)

En `SimulatorChatTab.vue` mostrar banner cuando status===failed:

```vue
<v-banner v-if="snapshot?.status === 'failed'" color="error" :icon="'mdi-alert-circle'">
  <template #text>
    <strong>Simulación detenida.</strong> {{ snapshot?.error_message || 'Error desconocido.' }}
    Cambia el modo a "Mock" si la causa es conexión con Microsip.
  </template>
</v-banner>
```

### C.4 — env() fuera de configs

```bash
cd Backend
grep -rn "env(" app/ --include="*.php" | grep -v "// "
```

Para cada hallazgo:
- Si la variable existe en algún `config/`, cambiar `env('X')` por `config('archivo.x')`
- Si no existe, agregarla al config más cercano semánticamente

Validar al final:
```bash
php artisan config:cache
php artisan route:list  # debe seguir funcionando
php artisan config:clear
```

---

## Fase D — Verificación

### Bug A
1. Crear flow vacío en editor
2. Agregar `interactive_buttons` sin texto del mensaje
3. Click Guardar → debe aparecer diálogo de error listando: "Los botones interactivos requieren texto del mensaje."
4. Llenar el texto → Guardar → OK

### Bug B
1. Crear un flow con interactive_buttons mal configurado en BD (manualmente con tinker)
2. Mandar mensaje al endpoint
3. Verificar response:
   ```json
   {
     "received": true,
     "handled_by_flow": false,
     "dispatch_status": "failed",
     "execution_id": 7,
     "error": "InteractiveButtonsNodeHandler: payload.text vacío"
   }
   ```

### Bug A original del Flow 1
Arreglar el Node #2 del Flow 1:
```php
php artisan tinker
$node = App\Models\Flow\FlowNode::find(2);
$payload = $node->payload;
$payload['text'] = '¿Qué deseas hacer?';
$node->payload = $payload;
$node->save();
```

Volver al widget → mandar "hola" → debe responder con "¿Qué deseas hacer?" + botones.

### Cleanup
```bash
php artisan cleanup:simulation-contacts --hours=24 --dry-run
```

### Config cache
```bash
php artisan config:cache && php artisan route:list && php artisan config:clear
```

### Mocks IA
Crear flow con nodo ai_message, activar simulación → debe responder [MOCK IA].

---

## Salida final esperada

```
✅ Mini-Prompt L1.5 completado

Bug A (validación payload):
- NodePayloadValidator creado con reglas para 4 tipos
- Validación integrada en FlowBuilderController::update
- UI muestra diálogo cuando hay errores 422
- Validado: nodo interactive_buttons sin text → bloquea guardado con mensaje claro

Bug B (errors silenciosos):
- DTO DispatchResult creado
- FlowDispatcher::handleIncomingMessage devuelve DispatchResult en vez de bool
- 2 callers actualizados (WebChatController, WhatsappWebhookController si existe)
- Response del endpoint incluye dispatch_status, execution_id, error
- Validado: error real visible en la respuesta del endpoint

Bug A original (Flow 1):
- Node #2 actualizado con payload.text = "¿Qué deseas hacer?"
- Mandar "hola" en widget → bot responde con mensaje + botones ✓

L1 original:
- Comando cleanup:simulation-contacts creado + scheduled diario 3AM
- FlowSimulationService::reset() borra Contact sim_ huérfano
- Mocks IA: ai_message/ai_collect/ai_classify/survey responden [MOCK] en simulación
- UX banner cuando simulator en modo Real con puente Microsip caído
- env() fuera de configs migrado: N llamadas movidas a config(*)
- php artisan config:cache ahora funciona sin romper

Hallazgos: [...]

Pendientes:
- Prompt 5: handlers Microsip reales (cuando puente esté listo)
```
