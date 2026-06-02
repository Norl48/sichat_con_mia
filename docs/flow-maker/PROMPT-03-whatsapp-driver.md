# PROMPT 3 — Implementar `WhatsAppDriver::send()` reusando código existente

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, después de haber ejecutado Prompts 1 y 2. Pega este archivo completo.

---

## Pre-requisitos

- ✅ Prompts 1 y 2 ejecutados y validados
- ✅ `php artisan migrate` corrido — todas las tablas existen
- ✅ Verificación con tinker: `app(App\Services\Flow\FlowIntegrationService::class)->registeredTypes()` devuelve 19 tipos
- ✅ El bot legacy (`Contact::botReply()`) sigue funcionando normalmente para mensajes que no entran a un flow

---

## Contexto

El motor del FlowMaker está listo, **pero ninguno de los handlers puede enviar mensajes reales todavía** porque el `WhatsAppDriver::send()` lanza una excepción intencional. Este prompt implementa el envío.

**Principio rector:** Sichat ya envía mensajes de WhatsApp de los 8 tipos que el motor necesita. Esa lógica está probada en producción y NO la vamos a reescribir. El driver es solo un **adaptador delgado** que traduce `MessageEnvelope` → llamada al código existente.

Según `docs/flow-maker/00-analisis.md` §4:

- WhatsApp Cloud API: ya implementada
- Controller principal de envío: detectado en el análisis
- Trait: `Backend/app/Traits/WhatsAppTrait.php`
- Variables env: ya en uso
- Tipos soportados: text, image, video, audio, document, interactive_buttons, interactive_list, template, location_request

Tu trabajo es **descubrir cómo se invoca cada tipo hoy** y construir el adaptador.

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees `00-analisis.md` §4 completa antes de tocar nada.
✅ Lees el código existente de envío end-to-end: trait + controller(s) + cualquier helper. Identifica los **métodos públicos o de trait** que efectivamente hacen la llamada HTTP a Meta.
✅ Reusas esos métodos. La forma de hacerlo (DI, instanciación directa, llamada estática, mover a un servicio compartido) la decides según lo que veas.
✅ Documentas la decisión arquitectural al inicio del archivo `WhatsAppDriver.php` con un docblock que explique **por qué** elegiste esa forma de reusar.
✅ Si encuentras que la lógica de envío está atrapada dentro de un método de controlador con responsabilidades múltiples (autenticación + parseo de request + envío), **extrae solo la parte de envío a un servicio nuevo** `Backend/app/Services/Whatsapp/WhatsAppSender.php` y haz que tanto el controlador legacy como el driver lo usen. Esto es refactor mínimo y necesario, no rewrite.

### Lo que NO haces

❌ **No reescribas la lógica de WhatsApp desde cero.** Si te ves armando manualmente el payload JSON para Meta, párate — ya existe ese código en algún lado.
❌ **No modifiques las firmas de los métodos existentes** del controller o trait que vas a reusar. Si los métodos no son llamables como están (porque dependen del Request o de la sesión), extrae a servicio en vez de modificar.
❌ **No toques el handler ni el motor del FlowMaker.** Solo el driver.
❌ **No instales `guzzlehttp/guzzle` ni nada nuevo.** Lo que ya usa Sichat para HTTP a Meta lo seguimos usando.
❌ **No cambies variables env**. Las que ya existen son las que tenemos.
❌ **No envíes mensajes de prueba a números reales desde Claude Code automáticamente.** Si pruebas, lo haces solo via `dd($payload)` ANTES del HTTP, o usando un número que tú controlas y solo si el usuario lo aprueba explícitamente. (En la sección de Verificación se aclara cómo.)

---

## Fase 0 — Pre-flight

1. Releer `docs/flow-maker/00-analisis.md` §4 completo.
2. Listar archivos relevantes:
   ```bash
   ls -la Backend/app/Http/Controllers/Whatsapp*.php
   ls -la Backend/app/Http/Controllers/HelpersChatController.php
   ls -la Backend/app/Traits/WhatsAppTrait.php
   grep -rn "graph.facebook.com\|/messages\|whatsapp" Backend/app --include="*.php" -l | head -20
   ```
3. Leer en este orden:
   - `Backend/app/Traits/WhatsAppTrait.php` completo
   - `Backend/app/Http/Controllers/WhatsappController.php` completo
   - `Backend/app/Http/Controllers/HelpersChatController.php` (si > 500 líneas, usa `view` con rangos + `grep` para términos como `interactive`, `template`, `image`, `video`, `audio`, `document`, `location`, `messages`, `Http::post`)
   - Cualquier otro controller que el grep haya identificado

4. **Producir un inventario** mental (no archivo) de:
   - Qué método pública/trait hace POST a `graph.facebook.com/.../messages` realmente
   - Qué parámetros recibe (¿`$phone`, `$payload`, `$options`?)
   - Qué devuelve (¿`Response` de Laravel HTTP? ¿array? ¿el `wamid`?)
   - Cómo se construye el payload de cada uno de los 8 tipos
   - Dónde se manejan errores y cómo

5. Decidir la estrategia:
   - **A. Reusar directamente** un método existente que ya recibe phone + payload genérico
   - **B. Llamar a varios métodos separados** del controlador o trait (uno por tipo)
   - **C. Extraer a un servicio nuevo** porque los métodos existentes están acoplados al Request

   Documenta la elección en el docblock del driver, una línea.

---

## Fase 1 — (Opcional) Servicio `WhatsAppSender`

**Solo si la estrategia C aplica.** Si los métodos existentes son llamables tal cual (estrategias A o B), salta esta fase y ve a Fase 2.

Crea `Backend/app/Services/Whatsapp/WhatsAppSender.php` con la **lógica mínima extraída** del controller/trait:

- Constructor que reciba o resuelva las credenciales (token, phone_number_id) desde `config()`
- Un método público por tipo de mensaje:
  - `sendText(string $toPhone, string $text): array`
  - `sendImage(string $toPhone, string $url, ?string $caption = null): array`
  - `sendVideo(string $toPhone, string $url, ?string $caption = null): array`
  - `sendAudio(string $toPhone, string $url): array`
  - `sendDocument(string $toPhone, string $url, ?string $caption = null, ?string $filename = null): array`
  - `sendInteractiveButtons(string $toPhone, string $bodyText, array $buttons, ?string $header = null, ?string $footer = null): array`
  - `sendInteractiveList(string $toPhone, string $bodyText, array $sections, ?string $buttonText = null, ?string $header = null, ?string $footer = null): array`
  - `sendLocationRequest(string $toPhone, string $text): array`
- Cada método devuelve un array con al menos `['message_id' => 'wamid.xxx', 'raw' => $rawResponse]`
- Si la API devuelve error: lanzar `\App\Services\Whatsapp\Exceptions\WhatsAppSendException` con el detalle de Meta

**Importante:** la lógica DEBE ser la misma que el código existente usa. No "mejorada", no "limpia" — la misma. Esto es para minimizar riesgo en el sistema en producción.

Luego, **opcionalmente**, hacer que el controller existente llame a este servicio en vez de armar el payload inline. Pero esto es solo si ves claro que no rompes nada; si tienes duda, déjalo y que el controller siga como estaba (duplicación temporal, se limpia después).

---

## Fase 2 — Implementar `WhatsAppDriver::send()`

Reemplaza el placeholder actual de `Backend/app/Services/Flow/Drivers/WhatsAppDriver.php`. Estructura esperada:

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Models\Contact;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
/* ... imports según estrategia elegida ... */

/**
 * Driver del canal WhatsApp.
 *
 * Estrategia de reuso: [A | B | C — explicar en una línea por qué]
 *
 * Cada tipo de MessageEnvelope se traduce al método/payload equivalente
 * de la API de WhatsApp Cloud, reusando el código de envío existente en
 * [archivo:método] que ya está validado en producción.
 */
class WhatsAppDriver implements ChannelDriver
{
    public function __construct(
        // Inyectar dependencias según estrategia
    ) {}

    public function name(): string
    {
        return 'whatsapp';
    }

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
        $phone = $this->resolvePhone($contact);

        $result = match ($envelope->type) {
            MessageEnvelope::TYPE_TEXT => $this->sendText($phone, $envelope),
            MessageEnvelope::TYPE_IMAGE => $this->sendImage($phone, $envelope),
            MessageEnvelope::TYPE_VIDEO => $this->sendVideo($phone, $envelope),
            MessageEnvelope::TYPE_AUDIO => $this->sendAudio($phone, $envelope),
            MessageEnvelope::TYPE_DOCUMENT => $this->sendDocument($phone, $envelope),
            MessageEnvelope::TYPE_LOCATION_REQUEST => $this->sendLocationRequest($phone, $envelope),
            MessageEnvelope::TYPE_BUTTONS => $this->sendButtons($phone, $envelope),
            MessageEnvelope::TYPE_LIST => $this->sendList($phone, $envelope),
            default => throw new \InvalidArgumentException("Envelope type not supported by WhatsAppDriver: {$envelope->type}"),
        };

        // Persistir el mensaje saliente en la tabla messages
        $this->persistOutgoingMessage($contact, $envelope, $result['message_id']);

        return $result['message_id'];
    }

    // --- Métodos privados por tipo (cada uno traduce envelope → llamada existente) ---

    private function sendText(string $phone, MessageEnvelope $envelope): array { /* ... */ }
    private function sendImage(string $phone, MessageEnvelope $envelope): array { /* ... */ }
    // ... etc

    private function resolvePhone(Contact $contact): string
    {
        // El campo del teléfono en contacts según 00-analisis.md §5 — usa el nombre exacto que viste
        return $contact->phone; // ajustar al campo real
    }

    /**
     * Inserta el mensaje saliente en la tabla messages para que aparezca en el chat
     * igual que los mensajes enviados manualmente por un agente humano.
     *
     * IMPORTANTE: usar el mismo patrón que el código existente usa para mensajes
     * salientes — mismas columnas, mismos valores por defecto. Si el código existente
     * dispara eventos (MessageSent, etc.), dispararlos también aquí para que el
     * frontend reciba el mensaje en tiempo real vía Pusher.
     */
    private function persistOutgoingMessage(Contact $contact, MessageEnvelope $envelope, string $channelMessageId): void
    {
        // Implementar siguiendo el patrón existente en [archivo:método identificado en Fase 0]
        // Campos críticos:
        //   - channel = 'whatsapp'
        //   - channel_message_id = $channelMessageId
        //   - fb_message_id = $channelMessageId (mantener para compatibilidad)
        //   - is_message_by_contact = false (es saliente, del bot)
        //   - contact_id = $contact->id
        //   - body/message/contenido = texto principal del envelope
        //   - type/kind = mapear envelope->type a la convención de Sichat
        //   - cualquier otra columna que el código existente llene
    }
}
```

### Detalles importantes por tipo

**TEXT:** Solo texto plano. Sin formato extra.

**IMAGE/VIDEO/AUDIO/DOCUMENT:**
- Usa `$envelope->mediaUrl` como URL del recurso
- Usa `$envelope->caption` para imagen/video/documento (audio no tiene caption)
- Para document, si el payload del nodo trae `filename`, usarlo; si no, derivarlo de la URL

**LOCATION_REQUEST:**
- Es un mensaje `interactive` con `type: location_request_message` según docs de Meta
- Solo lleva el texto del body ($envelope->text)

**BUTTONS:**
- `$envelope->buttons` es array de `['id' => 'btn_1', 'title' => 'Sí']`
- Meta limita a 3 botones máximo y title de 20 chars — **trunca** si excede, log un warning
- El `body` es `$envelope->text`, opcionalmente `header` y `footer`

**LIST:**
- `$envelope->listSections` es array de secciones, cada una con `title` y `rows`
- Cada row: `['id' => '...', 'title' => '...', 'description' => '...']`
- Meta limita: 10 sections, 10 rows totales, title 24 chars, description 72 chars — **trunca** y log warning

---

## Fase 3 — Manejo de errores

El driver tiene dos modos de fallar:

1. **Error de la API de Meta** (token expirado, número bloqueado, formato inválido, etc.)
   - El servicio/método existente probablemente ya hace `Log::error` y/o lanza excepción
   - El driver propaga lanzando `\App\Services\Flow\Exceptions\FlowHandlerException` (con `nodeId` siendo el del nodo que está corriendo — pero el driver no lo conoce; entonces lanza una excepción genérica y deja que el handler la atrape)
   - Mejor patrón: en el handler base (`BaseNodeHandler`), envolver la llamada al driver en try/catch y convertir cualquier `\Throwable` que venga del driver en `FlowHandlerException($e->getMessage(), $node->id, $e)`

2. **Error de red** (timeout, DNS, 5xx de Meta)
   - El código existente debería tener retry; si no lo tiene, **NO agregues retry aquí**. Es un cambio en otro lado. Solo propaga la excepción.

> **Modificación aprobada en `BaseNodeHandler.php`** (única modificación al código del Prompt 2): agregar el wrap try/catch en un método protegido `protected function sendOrFail(Contact $contact, MessageEnvelope $envelope, FlowNode $node): string` que llame al driver y convierta excepciones. Los handlers concretos pueden llamar este método en vez del driver directo. Esto es opcional pero recomendado — si lo haces, actualiza los 9 handlers concretos que envían mensajes (Message, Image, Video, Audio, Document, LocationRequest, InteractiveButtons, InteractiveList) para usar `$this->sendOrFail(...)`.

---

## Fase 4 — Eventos para tiempo real

Si en Fase 0 detectaste que el código existente dispara eventos al enviar (probablemente `MessageSent`, `Chatlistchange`, etc. según el `00-analisis.md` §5), **el driver debe disparar los mismos eventos** en `persistOutgoingMessage()`. Es lo que hace que el frontend Vue reciba el mensaje saliente vía Pusher en tiempo real, sin importar si lo mandó un humano o el bot.

Concretamente:

```php
event(new \App\Events\MessageSent($message)); // o el nombre exacto del evento
event(new \App\Events\Chatlistchange($contact)); // si aplica
```

(Adapta a los nombres exactos que detectaste.)

---

## Fase 5 — Verificación

```bash
# Sintaxis
cd Backend
php -l app/Services/Flow/Drivers/WhatsAppDriver.php
php -l app/Services/Whatsapp/WhatsAppSender.php   # solo si lo creaste

# Que el contenedor lo siga resolviendo
php -r "
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\$driver = \$app->make(App\Services\Flow\Drivers\WhatsAppDriver::class);
echo 'Driver name: ' . \$driver->name() . PHP_EOL;
echo 'Supports text: ' . (\$driver->supports('text') ? 'yes' : 'no') . PHP_EOL;
echo 'Supports buttons: ' . (\$driver->supports('buttons') ? 'yes' : 'no') . PHP_EOL;
"

# Smoke test SIN enviar a Meta — solo construcción del payload
# (esto requiere instrumentar temporalmente o usar un contacto de prueba conocido)
```

### Prueba real (OPCIONAL — solo si el usuario lo aprueba)

> **No ejecutes esto automáticamente.** Solo si el usuario dice explícitamente "prueba con mi número".

```bash
cd Backend && php artisan tinker
```

```php
// Reemplaza '<TU_CONTACT_ID>' por el id de un contacto que tú controles (un número tuyo de WhatsApp Business)
$contact = App\Models\Contact::find(<TU_CONTACT_ID>);
$envelope = App\Services\Flow\DTOs\MessageEnvelope::text('Prueba FlowMaker desde WhatsAppDriver');
$driver = app(App\Services\Flow\Drivers\WhatsAppDriver::class);
$messageId = $driver->send($contact, $envelope);
echo "Enviado, message_id: {$messageId}";
```

Si llega el mensaje a tu WhatsApp, el driver funciona end-to-end. Si no, revisa logs en `storage/logs/laravel.log` y reporta el error.

---

## Salida final esperada

```
✅ Prompt 3 completado

Estrategia de reuso elegida: [A / B / C]
Razón: [una línea]

Archivos modificados:
- Backend/app/Services/Flow/Drivers/WhatsAppDriver.php — implementación completa (XX líneas)
- [otros archivos si hubo extracción a servicio]

Archivos nuevos (si los hubo):
- Backend/app/Services/Whatsapp/WhatsAppSender.php (si aplicó estrategia C)
- Backend/app/Services/Whatsapp/Exceptions/WhatsAppSendException.php (si aplicó)

Modificaciones opcionales aplicadas:
- BaseNodeHandler::sendOrFail() agregado: [sí/no]
- Handlers concretos actualizados a usar sendOrFail: [N/9]
- Eventos disparados en persistOutgoingMessage: [lista de event classes]

Verificación PHP -l: sin errores
Verificación contenedor: driver resoluble, supports() devuelve los 8 tipos esperados

Hallazgos durante el trabajo:
- [...]
- ninguno

Pendientes que NO se implementaron (por diseño):
- WebChatDriver completo (Prompt 9)
- Handlers Microsip (Prompt 5)
- Handlers IA (prompt posterior)
- Propagación de input rico al motor para botones/listas/ubicación/media (Prompt 4.5 — antes del Prompt 5)
```
