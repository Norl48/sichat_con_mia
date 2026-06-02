# PROMPT 4.5 — Propagación de input rico (botones, listas, ubicación, media) al motor

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. No depende del puente Microsip ni de Prompt 4a/4b — toca solo el lado WhatsApp/webhook.

---

## Pre-requisitos

- ✅ Prompts 1, 2, 3 ejecutados y validados
- ✅ El bot legacy (`Contact::botReply()`) sigue funcionando — mensajes de texto entrantes lo disparan
- ✅ El driver `WhatsAppDriver` envía mensajes a WhatsApp correctamente (Prompt 3)
- ✅ El `FlowDispatcher` está integrado en `Contact::botReply()` desde Prompt 2

---

## Contexto y problema a resolver

En Prompt 2, Claude Code integró el `FlowDispatcher` dentro de `Contact::botReply()` porque ese es el funnel real de Sichat para mensajes entrantes. Esa decisión fue correcta, **pero tiene un trade-off documentado:**

> *"El UserInput se construye solo con texto (kind=text). Button/list reply de WhatsApp llegan ya traducidos a texto por el controller antes de pasar a sendMessage→botReply, así que el motor los ve como texto plano. Para input rico (button_id, list_id, location, media) habrá que mover la integración al controller en un prompt posterior si se requiere."*

Esto significa que **hoy mismo:**

- Botones: funcionan parcialmente (llega el texto del título, no el `button_id`)
- Listas: igual (llega el texto del row, no el `row_id`)
- Ubicación: se pierde (llega "📍 Ubicación" o vacío en lugar de las coordenadas)
- Imagen/video/audio/documento: se pierde la URL del media

**Por qué importa:** el Prompt 5 va a construir el nodo `microsip_articulo_picker` que muestra al cliente una lista interactiva con `row_id = "linea:42"`. Cuando el cliente tap, **necesitamos ese ID literal**, no el texto visible. Si dos líneas tienen el mismo nombre, perdemos. Si el cliente cambia el texto al responder ("Quiero TornilleriA"), perdemos.

Este prompt resuelve eso: **propagar el payload crudo del webhook hasta el `FlowInputInterpreter`** para que construya un `UserInput` rico.

---

## REGLAS CRÍTICAS

### Lo que SÍ haces

✅ Lees `00-analisis.md` §4 y §5 antes de tocar nada — necesitas el flujo exacto: `WhatsappWebhookController` → `Contact::sendMessage()` → `Contact::botReply()`.
✅ Lees los 3 archivos involucrados (`WhatsappWebhookController.php`, `Contact.php`, `Backend/app/Services/Flow/FlowInputInterpreter.php`) **antes de proponer cambios**.
✅ Eliges entre dos estrategias (ver Fase 1) y la documentas.
✅ Preservas el comportamiento del bot legacy: si el cliente entra con texto a una conversación sin flow activo, `Contact::botReply()` sigue respondiendo como hoy.
✅ Reusas el código existente del `WhatsappController` para resolver `media_id → URL pública` (no reimplementes la llamada a `graph.facebook.com/{media_id}`).
✅ Pruebas con payloads sintéticos antes de declarar éxito.

### Lo que NO haces

❌ **No rompas el bot legacy.** Si tu cambio elimina por accidente la respuesta automática de saludos (`Contact::botReply()` detecta "hola", "buenos días", etc.), es un regreso visible para clientes existentes.
❌ **No cambies el formato de los mensajes en la tabla `messages`.** El chat del agente humano sigue viendo lo mismo.
❌ **No toques los handlers del motor** — esos ya están bien. El cambio es en la capa de entrada del webhook.
❌ **No agregues paquetes.**
❌ **No modifiques migraciones ni schema.**
❌ **No reescribas `Contact.php` completo** — solo modifica los métodos involucrados.

---

## Fase 0 — Pre-flight: mapear el flujo real

Antes de generar nada, traza el flujo de un mensaje entrante. Usa `view` y `grep` para:

1. **`Backend/app/Http/Controllers/WhatsappWebhookController.php`** completo. Identifica:
   - El método que recibe el webhook (`receiveMessage`, `handle`, `index`, etc.)
   - Dónde se hace el parseo inicial del payload de WhatsApp (`$request->all()` → estructura)
   - Dónde se extrae el `from`, el `type` (text/interactive/location/image/etc.), y el contenido
   - Dónde se llama a `Contact::sendMessage()` o equivalente
   - Si hay un `Job` (ProcessWhatsappWebhook según `00-analisis.md`), el dispatch debe estar ahí

2. **`Backend/app/Models/Contact.php`** método `sendMessage()` y `botReply()`:
   - Qué parámetros recibe `sendMessage`
   - Cómo se persiste el mensaje entrante en la tabla `messages`
   - Dónde llama a `botReply()` (cuándo sí, cuándo no)
   - Dónde está la integración del `FlowDispatcher` (la que se puso en Prompt 2)

3. **`Backend/app/Jobs/ProcessWhatsappWebhook.php`** completo (si existe). Es muy probable que el webhook delegue a un job para procesar async — ahí está el verdadero "punto de propagación".

4. **`Backend/app/Services/Flow/FlowInputInterpreter.php`** método `fromWhatsapp()`. Ver qué espera como input y qué construye.

Producir mental el flujo exacto. **Si en `00-analisis.md` el flujo está descrito incompleto, anótalo en la salida final.**

---

## Fase 1 — Decidir estrategia de propagación

Dos opciones viables. Cuál elegir depende de cómo está estructurado el flujo real.

### Estrategia A — Parámetro opcional en `sendMessage`/`botReply`

Agregar un parámetro opcional `?array $rawPayload = null` a `Contact::sendMessage()` y/o `Contact::botReply()`. El controller (o el Job que procesa webhooks) lo pasa cuando lo tiene; el resto del código (mensajes manuales del agente, reasignaciones, etc.) no lo pasa y todo sigue funcionando como antes.

**Pros:**
- Compatibilidad total con código existente
- Cambio mínimo
- El bot legacy en `botReply()` no se mueve, se mejora

**Contras:**
- Pasar arrays "raw" hacia adentro de modelos no es lo más limpio
- Si en el futuro hay un tercer canal, hay que agregar otra capa

**Cuándo elegirla:** si el flujo es `Webhook → Job → Contact::sendMessage(...) → Contact::botReply()` y el `Job` recibe el payload crudo. Es el caso más probable.

### Estrategia B — Mover el `FlowDispatcher` al controller/job

Quitar la integración de `Contact::botReply()` y ponerla en el controller (o el job) justo después de la persistencia del mensaje, antes de llamar al funnel `sendMessage → botReply`. Si el flow maneja el mensaje, no se llama a `botReply`. Si no, se llama como hoy.

**Pros:**
- Separación más limpia: motor del FlowMaker arriba del modelo de dominio
- El controller tiene acceso natural al payload crudo

**Contras:**
- Toca más código
- Si hay otros entry points que llamen a `sendMessage` (reasignaciones, programaciones), no van a triggear flows. Para algunos casos eso es lo correcto (un mensaje del agente reasignado no debe arrancar un flujo), pero hay que confirmarlo.

**Cuándo elegirla:** si el flujo real es complicado y `sendMessage` se llama desde múltiples lugares, algunos de los cuales NO deben triggear flows.

### Cómo decides

1. Si todo el origen de mensajes entrantes pasa **siempre** por el webhook/job → Estrategia A es suficiente y más segura.
2. Si hay múltiples entry points y solo algunos deben triggear flows → Estrategia B.

**Documenta la decisión** en un comentario al inicio del archivo principal modificado, con una línea de razón.

---

## Fase 2 — Implementar (asumiendo Estrategia A; adaptar si eliges B)

> Si eliges Estrategia B, los pasos son análogos pero el lugar de los cambios cambia (controller/job en vez de modelo).

### 2.1 — Mejorar `FlowInputInterpreter::fromWhatsapp()`

Abre `Backend/app/Services/Flow/FlowInputInterpreter.php` y completa el método `fromWhatsapp()` para manejar **todos los tipos** del payload de WhatsApp Cloud API.

**Estructura típica de un payload de WhatsApp Cloud:**

```json
{
  "from": "5216141234567",
  "id": "wamid.HBgN...",
  "timestamp": "1700000000",
  "type": "text" | "interactive" | "location" | "image" | "video" | "audio" | "document",

  // Para type="text":
  "text": { "body": "..." },

  // Para type="interactive":
  "interactive": {
    "type": "button_reply" | "list_reply",
    "button_reply": { "id": "btn_1", "title": "Sí" },
    "list_reply": { "id": "row_1", "title": "Tornillería", "description": "..." }
  },

  // Para type="location":
  "location": { "latitude": 19.4, "longitude": -99.1, "name": "...", "address": "..." },

  // Para type="image"/"video"/"audio"/"document":
  "image" | "video" | "audio" | "document": {
    "id": "media_id_aqui",
    "mime_type": "image/jpeg",
    "sha256": "...",
    "caption": "..." // solo image/video/document
  }
}
```

Implementación:

```php
public function fromWhatsapp(array $rawMessage): UserInput
{
    $type = $rawMessage['type'] ?? 'text';

    return match ($type) {
        'text' => new UserInput(
            kind: UserInput::KIND_TEXT,
            text: $rawMessage['text']['body'] ?? '',
            selectionId: null,
            location: null,
            mediaUrl: null,
            raw: $rawMessage,
        ),

        'interactive' => $this->interpretInteractive($rawMessage),

        'location' => new UserInput(
            kind: UserInput::KIND_LOCATION,
            text: $rawMessage['location']['name'] ?? null,
            selectionId: null,
            location: [
                'latitude' => (float) ($rawMessage['location']['latitude'] ?? 0),
                'longitude' => (float) ($rawMessage['location']['longitude'] ?? 0),
                'name' => $rawMessage['location']['name'] ?? null,
                'address' => $rawMessage['location']['address'] ?? null,
            ],
            mediaUrl: null,
            raw: $rawMessage,
        ),

        'image', 'video', 'audio', 'document' => $this->interpretMedia($rawMessage, $type),

        default => new UserInput(
            kind: UserInput::KIND_UNKNOWN,
            text: null,
            selectionId: null,
            location: null,
            mediaUrl: null,
            raw: $rawMessage,
        ),
    };
}

private function interpretInteractive(array $raw): UserInput
{
    $interactive = $raw['interactive'] ?? [];
    $kind = $interactive['type'] ?? null;

    if ($kind === 'button_reply') {
        return new UserInput(
            kind: UserInput::KIND_BUTTON,
            text: $interactive['button_reply']['title'] ?? null,
            selectionId: $interactive['button_reply']['id'] ?? null,
            location: null,
            mediaUrl: null,
            raw: $raw,
        );
    }

    if ($kind === 'list_reply') {
        return new UserInput(
            kind: UserInput::KIND_LIST_SELECTION,
            text: $interactive['list_reply']['title'] ?? null,
            selectionId: $interactive['list_reply']['id'] ?? null,
            location: null,
            mediaUrl: null,
            raw: $raw,
        );
    }

    return new UserInput(
        kind: UserInput::KIND_UNKNOWN,
        text: null,
        selectionId: null,
        location: null,
        mediaUrl: null,
        raw: $raw,
    );
}

private function interpretMedia(array $raw, string $type): UserInput
{
    $media = $raw[$type] ?? [];
    $mediaId = $media['id'] ?? null;
    $caption = $media['caption'] ?? null;

    $mediaUrl = null;
    if ($mediaId) {
        try {
            $mediaUrl = $this->resolveMediaUrl($mediaId);
        } catch (\Throwable $e) {
            \Log::warning('No se pudo resolver media_id a URL', [
                'media_id' => $mediaId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    $kindMap = [
        'image' => UserInput::KIND_IMAGE,
        'video' => UserInput::KIND_VIDEO,
        'audio' => UserInput::KIND_AUDIO,
        'document' => UserInput::KIND_DOCUMENT,
    ];

    return new UserInput(
        kind: $kindMap[$type] ?? UserInput::KIND_UNKNOWN,
        text: $caption,
        selectionId: null,
        location: null,
        mediaUrl: $mediaUrl,
        raw: $raw,
    );
}

/**
 * Resuelve un media_id de WhatsApp a una URL temporal descargable.
 * Reusa el método existente en WhatsappController/WhatsAppTrait — no reimplementar.
 */
private function resolveMediaUrl(string $mediaId): ?string
{
    // En Fase 0 identifica el método existente que hace POST/GET a graph.facebook.com/{media_id}
    // y reusa esa lógica aquí. Patrones comunes:
    //   - Un método estático en WhatsAppTrait: WhatsAppTrait::getMediaUrl($mediaId)
    //   - Un método en WhatsappController instanciable
    //   - Un helper aparte
    //
    // Si está atrapado dentro de un método grande que hace más cosas (download + save local),
    // extrae SOLO la parte que devuelve la URL pública a un método nuevo del mismo trait,
    // y úsalo aquí.
    //
    // Documenta en este comentario qué método terminaste usando.

    // ... implementación ...
}
```

**Importante para `resolveMediaUrl`:**

- Si la lógica existente DESCARGA el media y lo guarda como archivo local, **eso aplica para el flujo de chat manual** pero **NO debe pasar aquí** (el motor del flujo no necesita el archivo local, solo la URL temporal para inspeccionar).
- Si extraes lógica nueva, hazlo limpio: un método `getMediaUrl(string $mediaId): ?string` en el trait, que devuelva la URL temporal de Meta (válida ~5 min, suficiente para que el handler la procese).

### 2.2 — Agregar parámetro `$rawPayload` en `Contact::sendMessage()` y `Contact::botReply()`

> Esto si eliges Estrategia A. Si elegiste B, salta a 2.3.

Localiza los métodos en `Contact.php`. Cambia las firmas:

```php
// Antes:
public function sendMessage(/* ... params actuales ... */)
{
    // ...
    $this->botReply(/* ... */);
}

// Después:
public function sendMessage(/* ... params actuales ... */, ?array $rawPayload = null)
{
    // ... mismo cuerpo ...
    $this->botReply(/* ... */, $rawPayload);
}

// Y botReply:
public function botReply(/* ... params actuales ... */, ?array $rawPayload = null)
{
    // Reemplaza la integración del FlowDispatcher de Prompt 2:
    //
    // ANTES:
    //   $userInput = new UserInput(KIND_TEXT, $textoMensaje, ...);
    //   $dispatcher->handleIncomingMessage($this, $userInput, 'whatsapp');
    //
    // DESPUÉS:
    if ($rawPayload !== null) {
        $userInput = app(\App\Services\Flow\FlowInputInterpreter::class)->fromWhatsapp($rawPayload);
    } else {
        // Fallback: solo tenemos texto plano (caso del bot legacy o entry points sin payload crudo)
        $userInput = new \App\Services\Flow\DTOs\UserInput(
            kind: \App\Services\Flow\DTOs\UserInput::KIND_TEXT,
            text: $textoMensaje,  // adapta al nombre real de la variable que ya estaba en uso
            selectionId: null,
            location: null,
            mediaUrl: null,
            raw: [],
        );
    }

    $handledByFlow = app(\App\Services\Flow\FlowDispatcher::class)
        ->handleIncomingMessage($this, $userInput, 'whatsapp');

    if (!$handledByFlow) {
        // ... el código legacy de botReply intacto: saludos, palabras clave, etc. ...
    }
}
```

### 2.3 — Modificar el controller / Job para pasar el rawPayload

Localiza dónde se llama `Contact::sendMessage(...)` desde el webhook (controller o job). Agrega el parámetro:

```php
// Identifica el array del payload del mensaje individual
// (no del webhook completo; el webhook puede traer varios mensajes en `entry.changes.value.messages[]`)
$rawMessage = $entryMessage; // el item específico que se está procesando

$contact->sendMessage(
    /* ... params actuales ... */,
    rawPayload: $rawMessage,
);
```

**Otros entry points que llamen a `sendMessage()` (reasignaciones, agente humano, etc.) NO necesitan pasar `rawPayload`** — el default `null` los deja exactamente como estaban.

---

## Fase 3 — Verificación con payloads sintéticos

Antes de probar end-to-end (que requiere WhatsApp real), prueba el `FlowInputInterpreter` con payloads sintéticos:

```bash
cd Backend && php artisan tinker
```

```php
$interpreter = app(\App\Services\Flow\FlowInputInterpreter::class);

// 1. TEXTO
$ui = $interpreter->fromWhatsapp([
    'from' => '5216141234567',
    'type' => 'text',
    'text' => ['body' => 'Hola, quiero un tornillo'],
]);
echo "Kind: {$ui->kind}, Text: {$ui->text}\n";
// Esperado: Kind: text, Text: Hola, quiero un tornillo

// 2. BUTTON
$ui = $interpreter->fromWhatsapp([
    'from' => '5216141234567',
    'type' => 'interactive',
    'interactive' => [
        'type' => 'button_reply',
        'button_reply' => ['id' => 'btn_ver_catalogo', 'title' => 'Ver catálogo'],
    ],
]);
echo "Kind: {$ui->kind}, ID: {$ui->selectionId}, Title: {$ui->text}\n";
// Esperado: Kind: button, ID: btn_ver_catalogo, Title: Ver catálogo

// 3. LIST
$ui = $interpreter->fromWhatsapp([
    'from' => '5216141234567',
    'type' => 'interactive',
    'interactive' => [
        'type' => 'list_reply',
        'list_reply' => ['id' => 'linea:42', 'title' => 'Tornillería', 'description' => '15 productos'],
    ],
]);
echo "Kind: {$ui->kind}, ID: {$ui->selectionId}\n";
// Esperado: Kind: list_selection, ID: linea:42

// 4. LOCATION
$ui = $interpreter->fromWhatsapp([
    'from' => '5216141234567',
    'type' => 'location',
    'location' => ['latitude' => 28.6353, 'longitude' => -106.0889, 'name' => 'Cuauhtémoc'],
]);
echo "Kind: {$ui->kind}, Lat: {$ui->location['latitude']}, Lng: {$ui->location['longitude']}\n";
// Esperado: Kind: location, Lat: 28.6353, Lng: -106.0889

// 5. IMAGE (sin resolver URL, solo construcción del UserInput)
$ui = $interpreter->fromWhatsapp([
    'from' => '5216141234567',
    'type' => 'image',
    'image' => ['id' => 'fake_media_id_123', 'caption' => 'Mira esto', 'mime_type' => 'image/jpeg'],
]);
echo "Kind: {$ui->kind}, Caption: {$ui->text}\n";
// Esperado: Kind: image, Caption: Mira esto
// (mediaUrl será null si fake_media_id no se puede resolver — log warning esperado)
```

Si los 5 casos pasan, la lógica del interpreter es correcta.

---

## Fase 4 — Verificación end-to-end (opcional, requiere WhatsApp)

Solo si tienes el flujo de WhatsApp activo:

1. Crea un flujo mínimo en BD con un nodo `start` → `interactive_buttons` (con 2 botones distintos) → `condition` (rama por `sourceHandle`) → 2 nodos `message` ("clicaste botón A" / "clicaste botón B"):

```php
$flow = \App\Models\Flow\Flow::create([
    'name' => 'Test botones',
    'slug' => 'test-botones-input-rico',
    'is_active' => true,
    'purpose' => \App\Models\Flow\Flow::PURPOSE_GENERAL,
]);

$start = \App\Models\Flow\FlowNode::create([
    'flow_id' => $flow->id,
    'type' => 'start',
    'label' => 'Inicio',
    'position_x' => 0, 'position_y' => 0,
]);

$buttons = \App\Models\Flow\FlowNode::create([
    'flow_id' => $flow->id,
    'type' => 'interactive_buttons',
    'label' => 'Pregunta',
    'payload' => [
        'text' => '¿Qué opción prefieres?',
        'buttons' => [
            ['id' => 'opt_a', 'title' => 'Opción A'],
            ['id' => 'opt_b', 'title' => 'Opción B'],
        ],
    ],
    'position_x' => 200, 'position_y' => 0,
]);

$msgA = \App\Models\Flow\FlowNode::create([
    'flow_id' => $flow->id, 'type' => 'message',
    'payload' => ['text' => 'Elegiste Opción A correctamente ✅'],
    'position_x' => 400, 'position_y' => -50,
]);

$msgB = \App\Models\Flow\FlowNode::create([
    'flow_id' => $flow->id, 'type' => 'message',
    'payload' => ['text' => 'Elegiste Opción B correctamente ✅'],
    'position_x' => 400, 'position_y' => 50,
]);

\App\Models\Flow\FlowEdge::create([
    'flow_id' => $flow->id, 'source_node_id' => $start->id, 'target_node_id' => $buttons->id,
]);
\App\Models\Flow\FlowEdge::create([
    'flow_id' => $flow->id, 'source_node_id' => $buttons->id, 'target_node_id' => $msgA->id,
    'source_handle' => 'opt_a',
]);
\App\Models\Flow\FlowEdge::create([
    'flow_id' => $flow->id, 'source_node_id' => $buttons->id, 'target_node_id' => $msgB->id,
    'source_handle' => 'opt_b',
]);

// Trigger por keyword
\App\Models\Flow\FlowTrigger::create([
    'flow_id' => $flow->id,
    'trigger_type' => 'keyword',
    'trigger_data' => ['keywords' => ['probar botones']],
    'priority' => 100,
    'is_active' => true,
]);
```

2. Manda "probar botones" a tu número de WhatsApp Sichat → debe llegar el mensaje de botones.
3. Tap "Opción A" → debe llegar "Elegiste Opción A correctamente ✅" (no "Opción B"). Esto demuestra que el `selectionId='opt_a'` se propagó correctamente y el `FlowResolver` usó el `sourceHandle` para tomar la rama correcta.
4. Repite con "Opción B" en otra conversación.

**Si la rama tomada es siempre la misma o sale por default → la propagación falló.** Revisa logs.

> Si no tienes acceso a WhatsApp ahora, salta esta fase. La verificación de Fase 3 con payloads sintéticos es suficiente para asegurar que el interpreter funciona.

---

## Fase 5 — Verificación de no regresión

Asegúrate de que **el bot legacy sigue respondiendo a saludos**:

1. Sin ningún flow activo en BD (o desactiva todos los triggers de keywords genéricas).
2. Manda "Hola" a tu Sichat-WhatsApp desde un número de prueba.
3. Debe responderte como antes lo hacía `Contact::botReply()`.

Si NO responde, el fallback se rompió. Revisa que cuando `FlowDispatcher::handleIncomingMessage()` devuelve `false`, el código legacy de `botReply()` SÍ se ejecuta como antes.

---

## Salida final esperada

```
✅ Prompt 4.5 completado

Estrategia elegida: [A — parámetro opcional / B — mover al controller]
Razón: [una línea]

Archivos modificados:
- Backend/app/Services/Flow/FlowInputInterpreter.php — fromWhatsapp() completo con 5 tipos
- Backend/app/Models/Contact.php — sendMessage() y botReply() aceptan $rawPayload opcional
- Backend/app/Http/Controllers/WhatsappWebhookController.php — pasa el rawMessage al funnel
  (o el Job/método real que detectaste en Fase 0)
- [WhatsAppTrait.php si extrajiste getMediaUrl()]

Verificación con payloads sintéticos (Fase 3): 5/5 casos pasan
  - text → kind=text
  - button_reply → kind=button, selectionId=opt_a
  - list_reply → kind=list_selection, selectionId=linea:42
  - location → kind=location, coordenadas presentes
  - image → kind=image, caption capturado (mediaUrl null por fake_media_id, esperado)

Verificación end-to-end (Fase 4): [SÍ ejecutada / NO ejecutada — pendiente]
  - Botón A → rama A correcta: [sí/no/n/a]
  - Botón B → rama B correcta: [sí/no/n/a]

Verificación no regresión (Fase 5): bot legacy responde a saludos: [sí/no]

Hallazgos:
- [...]
- ninguno

Pendientes:
- Prompt 5: handlers Microsip — ya listos para construirse sobre input rico funcionando
```