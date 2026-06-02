# MINI-PROMPT DIAGNÓSTICO — handled_by_flow=false en web chat

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. Es un prompt SOLO DE LECTURA y agregar logs temporales — NO modifica lógica.
>
> Cuando termine, te entregará un reporte de diagnóstico que pegas en el chat para que se te dé el fix exacto.

---

## Contexto del bug

El web chat (Prompt 9a/9b) está validado al 95%. Falta el cierre: cuando un visitante envía "hola" desde el widget, el endpoint `POST /api/webchat/message` responde:

```json
{ "received": true, "handled_by_flow": false, "message_id": "wc_in_..." }
```

`handled_by_flow: false` significa que el `FlowDispatcher` recibió el mensaje pero decidió no procesarlo.

**Verificado ya:**
- ✅ Driver `webchat` registrado en `ChannelDriverRegistry`
- ✅ Mensaje se guarda en `messages` con `channel='webchat'`, `is_message_by_contact=1`, `value='hola'`, `contact_id=3323`
- ✅ Flow #1 "Prueba 1" tiene `is_active=true`
- ✅ Trigger #1 keyword `['hola','buenas','hi']` tiene `is_active=true`
- ✅ NO hay ejecuciones colgadas (se borraron las que estaban en status `failed`)
- ❌ Después de mandar "hola" otra vez, NO se crea ejecución nueva — el dispatcher devuelve false sin loggear nada útil

**Sospecha principal:** `FlowInputInterpreter::fromWhatsapp()` está construyendo el `UserInput` con `$input->text=null` cuando viene de webchat, porque el payload del webchat no es idéntico al de WhatsApp Cloud API y algún campo se pierde.

---

## OBJETIVO

Este prompt NO arregla nada — solo recolecta TODA la información necesaria para diagnosticar y la imprime en un formato consumible.

---

## REGLAS

✅ Leer archivos, no modificarlos (excepto los logs temporales que se agregan y se quitan al final)
✅ Al final, imprimir un REPORTE estructurado con secciones claras
✅ Ejecutar comandos en PowerShell (no bash)

❌ No tocar lógica del dispatcher, interpreter, controller
❌ No crear migraciones ni reinstalar nada

---

## Fase 1 — Recopilar archivos relevantes

Imprime el contenido completo de estos archivos:

```powershell
cd Backend
```

1. `app\Services\Flow\FlowDispatcher.php`
2. `app\Services\Flow\FlowInputInterpreter.php`
3. `app\Services\Flow\DTOs\UserInput.php`
4. `app\Http\Controllers\PublicApi\WebChatController.php` (solo el método `message()`)

Para cada uno, imprime:

```
========== ARCHIVO: <ruta> ==========
<contenido>
=====================================
```

---

## Fase 2 — Agregar logs temporales al dispatcher

Edita `Backend\app\Services\Flow\FlowDispatcher.php`.

Agrega al INICIO del método `handleIncomingMessage()`, justo después de la firma:

```php
public function handleIncomingMessage(Contact $contact, UserInput $input, string $channel): bool
{
    Log::info('[DIAG] FlowDispatcher::handleIncomingMessage', [
        'contact_id' => $contact->id,
        'channel' => $channel,
        'input' => [
            'text' => $input->text ?? '(null)',
            'type' => $input->type ?? '(null)',
            'all_properties' => get_object_vars($input),
        ],
    ]);

    try {
        // ... resto del código original sin cambios
```

Y al inicio de `findTriggeredFlowId()`, agrega:

```php
private function findTriggeredFlowId(Contact $contact, UserInput $input): ?int
{
    $triggers = FlowTrigger::query()
        ->where('is_active', true)
        ->orderBy('priority')
        ->with('flow')
        ->get();

    Log::info('[DIAG] findTriggeredFlowId', [
        'triggers_found' => $triggers->count(),
        'input_text' => $input->text ?? '(null)',
    ]);

    foreach ($triggers as $trigger) {
        Log::info('[DIAG] evaluating trigger', [
            'trigger_id' => $trigger->id,
            'type' => $trigger->trigger_type,
            'flow_id' => $trigger->flow_id,
            'flow_active' => $trigger->flow?->is_active,
            'trigger_data' => $trigger->trigger_data,
        ]);

        if ($trigger->flow === null || !$trigger->flow->is_active) {
            Log::info('[DIAG] skipped: flow inactive');
            continue;
        }

        $matches = $this->matchesTrigger($trigger, $contact, $input);
        Log::info('[DIAG] trigger match result', [
            'trigger_id' => $trigger->id,
            'matched' => $matches,
        ]);

        if ($matches) {
            return $trigger->flow_id;
        }
    }

    Log::info('[DIAG] no trigger matched');
    return null;
}
```

---

## Fase 3 — Agregar log temporal al controller

Edita `Backend\app\Http\Controllers\PublicApi\WebChatController.php`.

Encuentra el método `message()`. Justo ANTES de la línea donde llama a `$interpreter->fromWhatsapp($rawMessage)`, agrega:

```php
\Illuminate\Support\Facades\Log::info('[DIAG] WebChatController::message raw', [
    'validated' => $validated,
    'rawMessage' => $rawMessage,
]);
```

Y JUSTO DESPUÉS de construir `$userInput`:

```php
\Illuminate\Support\Facades\Log::info('[DIAG] WebChatController::message userInput', [
    'all_properties' => get_object_vars($userInput),
]);
```

---

## Fase 4 — Ejecutar prueba y capturar logs

```powershell
# Limpiar log
cd Backend
Clear-Content storage\logs\laravel.log -ErrorAction SilentlyContinue
```

Verifica que el servidor está corriendo (`php artisan serve` en otra terminal). Si no está, levántalo.

```powershell
# Verificar que está corriendo
$resp = Invoke-WebRequest -Uri "http://127.0.0.1:8000/api/webchat/config/sichat" -Method GET -Headers @{"Origin"="https://example.com"} -UseBasicParsing -ErrorAction SilentlyContinue
if ($resp.StatusCode -eq 200) { Write-Host "✓ Server corriendo" } else { Write-Host "✗ Server NO corriendo, ejecuta: php artisan serve" -ForegroundColor Red; exit 1 }
```

Ahora SIMULAR un mensaje desde el widget directamente con curl:

```powershell
$base = "http://127.0.0.1:8000/api/webchat"
$headers = @{ "Origin" = "https://example.com"; "Content-Type" = "application/json" }

# Init
$initBody = @{} | ConvertTo-Json -Compress
$init = Invoke-RestMethod -Method POST -Uri "$base/init" -Headers $headers -Body $initBody
$uuid = $init.visitor_uuid
Write-Host "Visitor UUID: $uuid"

# Mensaje "hola"
$msgBody = @{ visitor_uuid = $uuid; type = "text"; text = "hola" } | ConvertTo-Json -Compress
$msg = Invoke-RestMethod -Method POST -Uri "$base/message" -Headers $headers -Body $msgBody
Write-Host "Response: $($msg | ConvertTo-Json -Compress)"
```

---

## Fase 5 — Leer logs y otros datos clave

```powershell
# Logs
Write-Host "`n========== LOGS LARAVEL ==========" -ForegroundColor Cyan
Get-Content storage\logs\laravel.log
Write-Host "===================================`n" -ForegroundColor Cyan
```

```powershell
# Estado actual de la BD
php artisan tinker --execute="
echo '===== FLOWS ACTIVOS =====' . PHP_EOL;
\$flows = App\Models\Flow\Flow::where('is_active', true)->with('triggers')->get();
foreach (\$flows as \$f) {
    echo 'Flow #' . \$f->id . ' name=' . \$f->name . PHP_EOL;
    foreach (\$f->triggers as \$t) {
        echo '  Trigger #' . \$t->id . ' type=' . \$t->trigger_type . ' active=' . (\$t->is_active ? 'T' : 'F') . ' data=' . json_encode(\$t->trigger_data) . PHP_EOL;
    }
}
echo PHP_EOL . '===== ÚLTIMOS 3 MENSAJES WEBCHAT =====' . PHP_EOL;
\$msgs = App\Models\Message::where('channel', 'webchat')->latest('id')->take(3)->get();
foreach (\$msgs as \$m) {
    echo 'Msg #' . \$m->id . ' from=' . (\$m->is_message_by_contact ? 'visitor' : 'bot') . ' value=' . \$m->value . ' contact=' . \$m->contact_id . PHP_EOL;
}
echo PHP_EOL . '===== ÚLTIMAS 3 EJECUCIONES =====' . PHP_EOL;
\$execs = App\Models\Flow\FlowExecution::latest('id')->take(3)->get();
foreach (\$execs as \$e) {
    echo 'Exec #' . \$e->id . ' flow=' . \$e->flow_id . ' status=' . \$e->status . ' channel=' . \$e->channel . ' contact=' . \$e->contact_id . PHP_EOL;
}
"
```

---

## Fase 6 — Quitar logs temporales

Después de capturar todo, **revertir los cambios temporales** del `FlowDispatcher` y `WebChatController`. Quitar las líneas con `[DIAG]` que se agregaron en Fases 2 y 3.

```powershell
# Después de quitarlos, validar sintaxis
php -l app\Services\Flow\FlowDispatcher.php
php -l app\Http\Controllers\PublicApi\WebChatController.php
```

---

## Fase 7 — Reporte final

Imprime un reporte estructurado así (rellena con la data real):

```
═══════════════════════════════════════════════
REPORTE DE DIAGNÓSTICO — handled_by_flow=false
═══════════════════════════════════════════════

## 1. RESPONSE DEL ENDPOINT
{response del curl de Fase 4}

## 2. ARCHIVO: FlowDispatcher.php
{contenido}

## 3. ARCHIVO: FlowInputInterpreter.php
{contenido}

## 4. ARCHIVO: UserInput.php (DTO)
{contenido}

## 5. ARCHIVO: WebChatController::message()
{contenido del método solamente}

## 6. LOGS DE LA EJECUCIÓN
{contenido del laravel.log capturado en Fase 5}

## 7. ESTADO DE LA BD
{output del tinker en Fase 5}

═══════════════════════════════════════════════
HIPÓTESIS PRELIMINAR
═══════════════════════════════════════════════
[Si los logs muestran `input.text = '(null)'`]
→ El FlowInputInterpreter NO está extrayendo el texto del payload webchat correctamente.
   Bug en el método fromWhatsapp() (línea X): no maneja la estructura del payload simulado.

[Si los logs muestran `input.text = 'hola'` pero `no trigger matched`]
→ El matchesKeyword() está fallando. Probablemente input->text llega como objeto/array
   en lugar de string, o el case-folding no funciona.

[Si los logs NO aparecen]
→ El dispatcher NO está siendo invocado. El controller NO está llamando al dispatcher
   correctamente o falla antes.

[Si "Trigger MATCHED" aparece pero después algo falla]
→ El executor está fallando al iniciar. Stack trace en logs.
```

---

## Verificación

- Reporte impreso completo
- Logs temporales revertidos (verificable: ya no aparecen líneas `[DIAG]` en los archivos)
- `php -l` sin errores en los 2 archivos modificados temporalmente

---

## Salida final esperada

El usuario debe poder copiar TODO el reporte impreso y pegarlo en su próximo mensaje al chat de Claude, sin tener que ejecutar nada adicional.
