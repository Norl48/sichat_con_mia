# PROMPT 10 — Multi-número de WhatsApp

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo. Es un prompt grande pero coherente (~800 líneas).

---

## Pre-requisitos

- ✅ Prompts 0 a 9b ejecutados
- ✅ Web chat funcionando (validado al 100%)
- ✅ Hoy hay 1 número de WhatsApp configurado en `Backend/.env` (WHATSAPP_TOKEN, WHATSAPP_PHONE_ID, etc.)

---

## Contexto

Hoy Sichat soporta **1 solo número de WhatsApp** por instalación. Los datos del número viven en `.env`. El cliente quiere agregar más números (Ventas, Soporte, Cobranza...) con flows distintos para cada uno. Una sola empresa, varios números, una sola cuenta Meta Business.

Este prompt entrega:

1. **Tabla `bot_phone_numbers`** que reemplaza `.env` como fuente de datos del WhatsApp
2. **Migración automática** del número actual de `.env` a BD (cero downtime, cliente no nota nada)
3. **Asociación `bot_phone_id` en flows, triggers, mensajes y ejecuciones**
4. **UI admin "Números de WhatsApp"** en `/admin/configuracion` (CRUD + estadísticas)
5. **Selector de número en el editor de flow** (panel de propiedades del flujo)
6. **Filtro por número en el chat admin** (igual que ya tienes el filtro por canal)
7. **WhatsappWebhookController y WhatsAppDriver** adaptados para multi-número

---

## REGLAS CRÍTICAS

✅ La migración debe ser **idempotente y cero-downtime**: al ejecutarla, lo existente sigue funcionando exactamente igual.
✅ El token de WhatsApp se almacena **cifrado** (Laravel Crypt).
✅ Mantener fallback a `.env` SI la BD está vacía (compatibilidad por si la migración aún no corrió).
✅ `bot_phone_id` es **nullable** en flows/triggers/mensajes/ejecuciones por compat con históricos, pero los flows nuevos requieren tener un número asignado para poder ACTIVARSE.
✅ El webhook URL en Meta NO cambia. Se sigue usando el mismo endpoint, solo se enruta internamente según `phone_number_id` que viene en el payload.
✅ Todos los consultores pueden ver todos los números (con filtro visual).

❌ No reescribir el motor del FlowMaker, FlowExecutor, FlowResolver core.
❌ No tocar el web chat ni el SimulationDriver — esos siguen como están (web chat no tiene bot_phone_id porque no es un canal WhatsApp).
❌ No romper el bot legacy `Contact::botReply()` — si existe, debe seguir funcionando para mensajes que no caen en flow.
❌ No instalar paquetes nuevos.

---

## Fase 0 — Pre-flight

```powershell
cd Backend

# 1. Verificar dependencia actual del .env
grep -rn "WHATSAPP_TOKEN\|WHATSAPP_PHONE_ID\|WHATSAPP_API_VERSION\|WHATSAPP_BUSINESS_ACCOUNT" app/ config/ --include="*.php" | head -30
```

Listar todos los archivos que leen del `.env`. Anotarlos — esos son los que vamos a refactorizar para que lean de BD.

```powershell
# 2. Confirmar tablas existentes
php artisan tinker
```

```php
Schema::hasTable('flow_triggers') &&
Schema::hasTable('flow_executions') &&
Schema::hasTable('messages') &&
Schema::hasTable('contacts');
// Debe ser true
```

```php
// 3. Ver el schema actual de messages — ya tenemos channel, channel_message_id, etc.
Schema::getColumnListing('messages');
```

```php
// 4. Buscar dónde se guarda hoy la config WhatsApp (tal vez en una tabla webhook_config o similar)
\Illuminate\Support\Facades\DB::select("SHOW TABLES LIKE '%webhook%'");
\Illuminate\Support\Facades\DB::select("SHOW TABLES LIKE '%whatsapp%'");
\Illuminate\Support\Facades\DB::select("SHOW TABLES LIKE '%config%'");
```

Si encuentras alguna tabla de config, anotar — puede que parte de los datos ya estén ahí y solo falte multi-fila.

---

## Fase 1 — Migración: tabla `bot_phone_numbers` + columnas en otras tablas

### 1.1 — Crear tabla `bot_phone_numbers`

```bash
php artisan make:migration create_bot_phone_numbers_table
```

```php
Schema::create('bot_phone_numbers', function (Blueprint $table) {
    $table->id();
    $table->string('label', 60); // 'Ventas', 'Soporte', 'Cobranza'
    $table->string('display_number', 30); // '+52-614-111-1111' visible
    $table->string('phone_number_id', 50)->unique(); // ID que Meta entrega
    $table->string('whatsapp_business_account_id', 50)->nullable();
    $table->string('app_id', 50)->nullable();
    $table->text('access_token_encrypted'); // Crypt::encryptString()
    $table->string('verify_token', 100)->nullable(); // por si distinto entre números
    $table->string('api_version', 20)->default('v18.0');

    $table->boolean('is_active')->default(true);
    $table->boolean('is_primary')->default(false); // 1 marcado como principal
    $table->json('settings')->nullable(); // futuro: business hours, auto-reply, etc.

    $table->timestamp('last_message_at')->nullable();
    $table->unsignedInteger('messages_count')->default(0);
    $table->timestamps();

    $table->index('is_active');
});
```

### 1.2 — Agregar `bot_phone_id` a otras tablas (nullable)

```bash
php artisan make:migration add_bot_phone_id_to_existing_tables
```

```php
public function up(): void
{
    Schema::table('flows', function (Blueprint $t) {
        $t->foreignId('bot_phone_id')->nullable()->after('purpose')
            ->constrained('bot_phone_numbers')->nullOnDelete();
        $t->index('bot_phone_id');
    });

    Schema::table('flow_triggers', function (Blueprint $t) {
        $t->foreignId('bot_phone_id')->nullable()->after('priority')
            ->constrained('bot_phone_numbers')->nullOnDelete();
        $t->index('bot_phone_id');
    });

    Schema::table('messages', function (Blueprint $t) {
        $t->foreignId('bot_phone_id')->nullable()->after('channel')
            ->constrained('bot_phone_numbers')->nullOnDelete();
        $t->index('bot_phone_id');
    });

    Schema::table('flow_executions', function (Blueprint $t) {
        $t->foreignId('bot_phone_id')->nullable()->after('channel')
            ->constrained('bot_phone_numbers')->nullOnDelete();
        $t->index('bot_phone_id');
    });
}

public function down(): void
{
    foreach (['flows', 'flow_triggers', 'messages', 'flow_executions'] as $table) {
        Schema::table($table, function (Blueprint $t) {
            $t->dropForeign(['bot_phone_id']);
            $t->dropColumn('bot_phone_id');
        });
    }
}
```

### 1.3 — Seeder de migración del número actual

```bash
php artisan make:migration migrate_env_to_bot_phone_numbers
```

```php
use App\Models\BotPhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

public function up(): void
{
    // Solo migrar si la tabla está vacía (idempotente)
    if (BotPhoneNumber::count() > 0) {
        return;
    }

    $token = env('WHATSAPP_TOKEN') ?: env('FB_TOKEN') ?: env('WHATSAPP_ACCESS_TOKEN');
    $phoneId = env('WHATSAPP_PHONE_ID') ?: env('FB_PHONE_ID') ?: env('WHATSAPP_PHONE_NUMBER_ID');

    if (empty($token) || empty($phoneId)) {
        echo "⚠ WHATSAPP_TOKEN o WHATSAPP_PHONE_ID no encontrado en .env. Skip seed." . PHP_EOL;
        return;
    }

    $primary = BotPhoneNumber::create([
        'label' => 'Principal',
        'display_number' => env('WHATSAPP_DISPLAY_NUMBER', 'Número principal'),
        'phone_number_id' => $phoneId,
        'whatsapp_business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID', null),
        'app_id' => env('WHATSAPP_APP_ID', null),
        'access_token_encrypted' => Crypt::encryptString($token),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN', null),
        'api_version' => env('WHATSAPP_API_VERSION', 'v18.0'),
        'is_active' => true,
        'is_primary' => true,
    ]);

    // Asignar TODO lo existente al primer número
    DB::table('flows')->whereNull('bot_phone_id')->update(['bot_phone_id' => $primary->id]);
    DB::table('flow_triggers')->whereNull('bot_phone_id')->update(['bot_phone_id' => $primary->id]);
    DB::table('flow_executions')
        ->whereNull('bot_phone_id')
        ->where('channel', 'whatsapp')
        ->update(['bot_phone_id' => $primary->id]);
    DB::table('messages')
        ->whereNull('bot_phone_id')
        ->where('channel', 'whatsapp')
        ->update(['bot_phone_id' => $primary->id]);

    echo "✅ Migrado a multi-número. Primary: '{$primary->label}' (ID: {$primary->id})" . PHP_EOL;
}

public function down(): void
{
    DB::table('flows')->update(['bot_phone_id' => null]);
    DB::table('flow_triggers')->update(['bot_phone_id' => null]);
    DB::table('flow_executions')->update(['bot_phone_id' => null]);
    DB::table('messages')->update(['bot_phone_id' => null]);
    BotPhoneNumber::truncate();
}
```

### 1.4 — Ejecutar migraciones

```bash
php artisan migrate
```

Verificar:
```bash
php artisan tinker --execute="echo App\Models\BotPhoneNumber::count() . ' números registrados';"
```

---

## Fase 2 — Modelo Eloquent `BotPhoneNumber`

`Backend/app/Models/BotPhoneNumber.php`:

```php
<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class BotPhoneNumber extends Model
{
    protected $table = 'bot_phone_numbers';

    protected $fillable = [
        'label', 'display_number', 'phone_number_id',
        'whatsapp_business_account_id', 'app_id',
        'access_token_encrypted', 'verify_token', 'api_version',
        'is_active', 'is_primary', 'settings',
        'last_message_at', 'messages_count',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
        'settings' => 'array',
        'last_message_at' => 'datetime',
    ];

    protected $hidden = ['access_token_encrypted'];

    public function flows(): HasMany
    {
        return $this->hasMany(\App\Models\Flow\Flow::class, 'bot_phone_id');
    }

    public function setAccessToken(string $plain): void
    {
        $this->access_token_encrypted = Crypt::encryptString($plain);
    }

    public function getAccessToken(): ?string
    {
        if (empty($this->access_token_encrypted)) return null;
        try {
            return Crypt::decryptString($this->access_token_encrypted);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Lookup por phone_number_id (lo que viene en webhook payload de Meta)
     */
    public static function findByPhoneNumberId(string $phoneNumberId): ?self
    {
        return self::where('phone_number_id', $phoneNumberId)
            ->where('is_active', true)
            ->first();
    }

    public static function primary(): ?self
    {
        return self::where('is_active', true)
            ->where('is_primary', true)
            ->first()
            ?? self::where('is_active', true)->orderBy('id')->first();
    }
}
```

---

## Fase 3 — Adaptar WhatsappWebhookController para multi-número

Encuentra el controller que maneja el webhook entrante (`WhatsappWebhookController`, `WebhookController`, o similar — busca dónde se decodifica `entry[0].changes[0].value.metadata.phone_number_id`).

En el método que procesa el payload (probablemente `webhook()` o `processWebhook()`):

```php
public function webhook(Request $request)
{
    $payload = $request->all();

    // Extraer phone_number_id del payload
    $entry = $payload['entry'][0] ?? null;
    $change = $entry['changes'][0] ?? null;
    $value = $change['value'] ?? null;
    $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

    if (!$phoneNumberId) {
        Log::warning('Webhook sin phone_number_id', ['payload' => $payload]);
        return response('OK', 200);
    }

    // Lookup del número en BD
    $botPhone = \App\Models\BotPhoneNumber::findByPhoneNumberId($phoneNumberId);
    if (!$botPhone) {
        Log::warning('Webhook para número desconocido', [
            'phone_number_id' => $phoneNumberId,
        ]);
        return response('OK', 200); // 200 para que Meta no reintente
    }

    // ... el resto del procesamiento existente, pasando $botPhone al pipeline
    // Cuando guardes mensajes o crees ejecuciones, agregar bot_phone_id = $botPhone->id
}
```

Y donde se guardan los mensajes entrantes en `messages`, agregar:
```php
'bot_phone_id' => $botPhone->id,
```

Y donde se invoca `FlowDispatcher::handleIncomingMessage()`, pasar el `bot_phone_id` por contexto. Para esto:

### 3.1 — Extender el contrato del dispatcher

Edita `Backend/app/Services/Flow/FlowDispatcher.php`. Cambiar la firma:

```php
public function handleIncomingMessage(
    Contact $contact,
    UserInput $input,
    string $channel,
    ?int $botPhoneId = null  // ← NUEVO parámetro opcional
): DispatchResult {
    // ...
    $flowId = $this->findTriggeredFlowId($contact, $input, $botPhoneId);
    // ...
    $execution = $this->executor->start($flowId, $contact, $channel, $botPhoneId);
    // ...
}

private function findTriggeredFlowId(
    Contact $contact,
    UserInput $input,
    ?int $botPhoneId = null
): ?int {
    $query = FlowTrigger::query()
        ->where('is_active', true)
        ->whereHas('flow', fn($q) => $q->where('is_active', true))
        ->orderBy('priority');

    // CRÍTICO: filtrar triggers por bot_phone_id
    // - bot_phone_id = X → solo aplica al número X
    // - bot_phone_id = null → trigger global (aplica a todos)
    if ($botPhoneId !== null) {
        $query->where(function ($q) use ($botPhoneId) {
            $q->where('bot_phone_id', $botPhoneId)
              ->orWhereNull('bot_phone_id'); // permitir globales
        });
    }

    $triggers = $query->with('flow')->get();
    foreach ($triggers as $trigger) {
        if ($this->matchesTrigger($trigger, $contact, $input)) {
            return $trigger->flow_id;
        }
    }
    return null;
}
```

### 3.2 — Extender FlowExecutor::start()

```php
public function start(int $flowId, Contact $contact, string $channel, ?int $botPhoneId = null): FlowExecution
{
    // ... lógica existente
    $execution = FlowExecution::create([
        'flow_id' => $flowId,
        'contact_id' => $contact->id,
        'channel' => $channel,
        'bot_phone_id' => $botPhoneId,  // ← NUEVO
        'status' => FlowExecution::STATUS_ACTIVE,
        // ...
    ]);
    // ... resto
}
```

### 3.3 — Adaptar callers

Buscar todos los callers del dispatcher:

```bash
grep -rn "handleIncomingMessage" Backend/app/
```

En el webhook de WhatsApp, pasar el `bot_phone_id`:
```php
$result = $dispatcher->handleIncomingMessage($contact, $userInput, 'whatsapp', $botPhone->id);
```

En el web chat, **no se pasa** (sigue null porque webchat no tiene número):
```php
$result = $dispatcher->handleIncomingMessage($contact, $userInput, 'webchat');
```

---

## Fase 4 — Adaptar WhatsAppDriver para multi-número

Edita `Backend/app/Services/Flow/Drivers/WhatsAppDriver.php` (o `WhatsAppSender` si lo hiciste como service).

El método `send()` debe usar el token del número correcto. Recibe el `bot_phone_id` desde el `FlowExecution`:

```php
public function send(Contact $contact, MessageEnvelope $envelope, FlowExecution $execution): string
{
    // Obtener el número desde la ejecución
    $botPhone = $execution->botPhoneNumber()->first()
        ?? \App\Models\BotPhoneNumber::primary();

    if (!$botPhone) {
        throw new \RuntimeException('No hay BotPhoneNumber disponible para enviar');
    }

    $token = $botPhone->getAccessToken();
    $phoneNumberId = $botPhone->phone_number_id;
    $apiVersion = $botPhone->api_version;

    if (empty($token)) {
        throw new \RuntimeException("Token no disponible para BotPhoneNumber #{$botPhone->id}");
    }

    // Construir la llamada a Graph API con $token y $phoneNumberId
    $url = "https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}/messages";

    // ... resto de la lógica existente, usando $token en lugar de env('WHATSAPP_TOKEN')

    // Al guardar el mensaje en messages, agregar bot_phone_id:
    $message = Message::create([
        // ...
        'bot_phone_id' => $botPhone->id,
        // ...
    ]);

    // Actualizar last_message_at del bot_phone
    $botPhone->update([
        'last_message_at' => now(),
        'messages_count' => $botPhone->messages_count + 1,
    ]);
}
```

Agrega la relación en `FlowExecution`:

```php
// app/Models/Flow/FlowExecution.php
public function botPhoneNumber()
{
    return $this->belongsTo(\App\Models\BotPhoneNumber::class, 'bot_phone_id');
}
```

---

## Fase 5 — Validación: flow no se puede activar sin bot_phone_id

Edita `Backend/app/Http/Controllers/Admin/FlowBuilderController.php`. En el endpoint que actualiza el flow (probablemente `update()`), validar antes de cambiar `is_active = true`:

```php
public function update(Request $request, Flow $flow): JsonResponse
{
    $validated = $request->validate([
        // ... reglas existentes
        'bot_phone_id' => 'nullable|exists:bot_phone_numbers,id',
        'is_active' => 'nullable|boolean',
    ]);

    // CRÍTICO: si se intenta activar el flow, debe tener bot_phone_id
    $willActivate = $validated['is_active'] ?? $flow->is_active;
    $hasBotPhone = !empty($validated['bot_phone_id']) || !empty($flow->bot_phone_id);

    if ($willActivate && !$hasBotPhone) {
        return response()->json([
            'message' => 'No se puede activar un flujo sin asignarle un número de WhatsApp',
            'errors' => ['bot_phone_id' => ['Selecciona el número de WhatsApp para este flujo antes de activarlo.']],
        ], 422);
    }

    $flow->update($validated);
    // ... resto
}
```

---

## Fase 6 — Backend: Controller admin de números

Crea `Backend/app/Http/Controllers/Admin/BotPhoneNumberController.php`:

```php
<?php
declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BotPhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BotPhoneNumberController extends Controller
{
    public function index(): JsonResponse
    {
        $numbers = BotPhoneNumber::orderBy('is_primary', 'desc')
            ->orderBy('label')
            ->get()
            ->map(fn($n) => [
                'id' => $n->id,
                'label' => $n->label,
                'display_number' => $n->display_number,
                'phone_number_id' => $n->phone_number_id,
                'whatsapp_business_account_id' => $n->whatsapp_business_account_id,
                'app_id' => $n->app_id,
                'api_version' => $n->api_version,
                'is_active' => $n->is_active,
                'is_primary' => $n->is_primary,
                'has_token' => !empty($n->access_token_encrypted),
                'has_verify_token' => !empty($n->verify_token),
                'last_message_at' => $n->last_message_at?->toIso8601String(),
                'messages_count' => $n->messages_count,
                'flows_count' => $n->flows()->count(),
            ]);

        return response()->json(['data' => $numbers]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateData($request, false);

        $number = DB::transaction(function () use ($validated) {
            // Si se marca como primary, desmarcar el actual
            if (!empty($validated['is_primary'])) {
                BotPhoneNumber::where('is_primary', true)->update(['is_primary' => false]);
            }

            $number = new BotPhoneNumber($validated);
            $number->setAccessToken($validated['access_token']);
            $number->save();

            return $number;
        });

        return response()->json(['data' => $number->fresh()], 201);
    }

    public function update(Request $request, BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        $validated = $this->validateData($request, true);

        DB::transaction(function () use ($validated, $botPhoneNumber) {
            if (!empty($validated['is_primary'])) {
                BotPhoneNumber::where('is_primary', true)
                    ->where('id', '!=', $botPhoneNumber->id)
                    ->update(['is_primary' => false]);
            }

            $botPhoneNumber->fill($validated);
            if (!empty($validated['access_token'])) {
                $botPhoneNumber->setAccessToken($validated['access_token']);
            }
            $botPhoneNumber->save();
        });

        return response()->json(['data' => $botPhoneNumber->fresh()]);
    }

    public function destroy(BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        if ($botPhoneNumber->flows()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar: hay flujos asociados a este número. Reasigna o elimina los flujos primero.',
            ], 422);
        }

        if ($botPhoneNumber->is_primary) {
            $next = BotPhoneNumber::where('id', '!=', $botPhoneNumber->id)->where('is_active', true)->first();
            if ($next) {
                $next->update(['is_primary' => true]);
            }
        }

        $botPhoneNumber->delete();
        return response()->json(['message' => 'Número eliminado']);
    }

    public function test(BotPhoneNumber $botPhoneNumber): JsonResponse
    {
        // Validar que el token funciona haciendo un GET a Graph API
        $token = $botPhoneNumber->getAccessToken();
        if (empty($token)) {
            return response()->json(['status' => 'error', 'message' => 'Sin token configurado'], 400);
        }

        $url = "https://graph.facebook.com/{$botPhoneNumber->api_version}/{$botPhoneNumber->phone_number_id}";

        try {
            $response = \Illuminate\Support\Facades\Http::withToken($token)->timeout(15)->get($url);
            if ($response->successful()) {
                $data = $response->json();
                return response()->json([
                    'status' => 'success',
                    'message' => 'Conexión exitosa con Meta',
                    'meta_data' => [
                        'display_phone_number' => $data['display_phone_number'] ?? null,
                        'verified_name' => $data['verified_name'] ?? null,
                        'quality_rating' => $data['quality_rating'] ?? null,
                    ],
                ]);
            }
            return response()->json([
                'status' => 'error',
                'message' => 'Error de Meta: ' . $response->status() . ' - ' . mb_substr($response->body(), 0, 200),
            ], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Excepción: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function validateData(Request $request, bool $isUpdate): array
    {
        return $request->validate([
            'label' => 'required|string|max:60',
            'display_number' => 'required|string|max:30',
            'phone_number_id' => 'required|string|max:50|unique:bot_phone_numbers,phone_number_id'
                . ($isUpdate ? ',' . $request->route('botPhoneNumber')->id : ''),
            'whatsapp_business_account_id' => 'nullable|string|max:50',
            'app_id' => 'nullable|string|max:50',
            'access_token' => $isUpdate ? 'nullable|string' : 'required|string',
            'verify_token' => 'nullable|string|max:100',
            'api_version' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'is_primary' => 'boolean',
        ]);
    }
}
```

### 6.1 — Rutas

Agregar al grupo de rutas admin:

```php
Route::apiResource('admin/bot-phone-numbers', BotPhoneNumberController::class);
Route::post('admin/bot-phone-numbers/{botPhoneNumber}/test', [BotPhoneNumberController::class, 'test']);
```

---

## Fase 7 — Frontend: pestaña "Números de WhatsApp" en Configuración

### 7.1 — Service

`Frontend/src/services/BotPhoneNumberService.js`:

```javascript
import axios from 'axios';

const BASE = '/admin/bot-phone-numbers';

export default {
    list() { return axios.get(BASE); },
    create(data) { return axios.post(BASE, data); },
    update(id, data) { return axios.put(`${BASE}/${id}`, data); },
    delete(id) { return axios.delete(`${BASE}/${id}`); },
    test(id) { return axios.post(`${BASE}/${id}/test`); },
};
```

### 7.2 — Componente de la pestaña

Crea `Frontend/src/components/Admin/Configuracion/BotPhoneNumbersTab.vue`:

```vue
<template>
  <div>
    <div class="d-flex align-center mb-3">
      <div>
        <h3 class="text-h6 font-weight-bold">Números de WhatsApp</h3>
        <p class="text-body-2 text-grey mb-0">
          Gestiona los números de WhatsApp Business conectados a Sichat.
        </p>
      </div>
      <v-spacer />
      <v-btn color="primary" prepend-icon="mdi-plus" @click="openCreateDialog">
        Agregar número
      </v-btn>
    </div>

    <v-divider class="mb-4" />

    <div v-if="loading" class="d-flex justify-center pa-4">
      <v-progress-circular indeterminate color="primary" />
    </div>

    <v-list v-else-if="numbers.length > 0" lines="two">
      <v-list-item v-for="n in numbers" :key="n.id" class="border mb-2 rounded">
        <template #prepend>
          <v-icon icon="mdi-whatsapp" color="success" size="large" />
        </template>

        <v-list-item-title class="d-flex align-center">
          <span class="font-weight-medium">{{ n.label }}</span>
          <v-chip v-if="n.is_primary" size="x-small" color="primary" variant="tonal" class="ml-2">
            Principal
          </v-chip>
          <v-chip size="x-small" :color="n.is_active ? 'success' : 'grey'" variant="tonal" class="ml-1">
            {{ n.is_active ? 'Activo' : 'Inactivo' }}
          </v-chip>
        </v-list-item-title>

        <v-list-item-subtitle>
          <div>{{ n.display_number }} · Phone ID: {{ n.phone_number_id }}</div>
          <div class="text-caption text-grey">
            {{ n.flows_count }} flujos · {{ n.messages_count }} mensajes
            <span v-if="n.last_message_at"> · Último: {{ formatDate(n.last_message_at) }}</span>
          </div>
        </v-list-item-subtitle>

        <template #append>
          <v-btn size="small" variant="text" icon="mdi-connection" @click="testNumber(n)"
                 :loading="testingId === n.id" title="Probar conexión" />
          <v-btn size="small" variant="text" icon="mdi-pencil" @click="openEditDialog(n)" />
          <v-btn size="small" variant="text" icon="mdi-delete" color="error"
                 @click="confirmDelete(n)" />
        </template>
      </v-list-item>
    </v-list>

    <v-alert v-else type="info" variant="tonal">
      No hay números configurados. Agrega tu primer número de WhatsApp para empezar.
    </v-alert>

    <!-- Dialog crear/editar -->
    <v-dialog v-model="dialog.open" max-width="700" persistent>
      <v-card>
        <v-card-title>
          <v-icon icon="mdi-whatsapp" color="success" class="mr-2" />
          {{ dialog.mode === 'create' ? 'Agregar número' : 'Editar número' }}
        </v-card-title>
        <v-card-text>
          <v-row>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.label" label="Etiqueta interna"
                            placeholder="Ventas, Soporte, Cobranza..."
                            density="compact" variant="outlined"
                            :error-messages="formErrors.label" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.display_number" label="Número visible"
                            placeholder="+52 614 111 1111"
                            density="compact" variant="outlined"
                            :error-messages="formErrors.display_number" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.phone_number_id" label="Phone Number ID (Meta)"
                            density="compact" variant="outlined"
                            hint="ID que Meta entrega al registrar el número"
                            persistent-hint
                            :error-messages="formErrors.phone_number_id" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.whatsapp_business_account_id"
                            label="WhatsApp Business Account ID (opcional)"
                            density="compact" variant="outlined" />
            </v-col>
            <v-col cols="12">
              <v-text-field v-model="form.access_token"
                            :label="dialog.mode === 'edit' ? 'Token de acceso (vacío = mantener actual)' : 'Token de acceso'"
                            :type="showToken ? 'text' : 'password'"
                            :append-inner-icon="showToken ? 'mdi-eye-off' : 'mdi-eye'"
                            @click:append-inner="showToken = !showToken"
                            density="compact" variant="outlined"
                            :error-messages="formErrors.access_token" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.verify_token" label="Verify Token (opcional)"
                            density="compact" variant="outlined" />
            </v-col>
            <v-col cols="12" md="6">
              <v-text-field v-model="form.api_version" label="API Version"
                            placeholder="v18.0"
                            density="compact" variant="outlined" />
            </v-col>
            <v-col cols="12" md="6">
              <v-switch v-model="form.is_active" label="Activo"
                        color="success" density="compact" hide-details inset />
            </v-col>
            <v-col cols="12" md="6">
              <v-switch v-model="form.is_primary" label="Marcar como principal"
                        color="primary" density="compact" hide-details inset />
            </v-col>
          </v-row>

          <v-alert v-if="dialog.error" type="error" variant="tonal" class="mt-3" closable>
            {{ dialog.error }}
          </v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" :disabled="saving" @click="dialog.open = false">Cancelar</v-btn>
          <v-btn color="primary" :loading="saving" @click="save">
            {{ dialog.mode === 'create' ? 'Crear' : 'Guardar' }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Dialog confirmar eliminar -->
    <v-dialog v-model="deleteDialog.open" max-width="500">
      <v-card>
        <v-card-title>¿Eliminar número?</v-card-title>
        <v-card-text>
          ¿Seguro que quieres eliminar <strong>{{ deleteDialog.number?.label }}</strong>?
          Esta acción no se puede deshacer. Si hay flujos asociados, primero debes reasignarlos.
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" @click="deleteDialog.open = false">Cancelar</v-btn>
          <v-btn color="error" :loading="deleting" @click="doDelete">Eliminar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="snackbar.show" :color="snackbar.color" timeout="3000">
      {{ snackbar.text }}
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import BotPhoneNumberService from '@/services/BotPhoneNumberService';

const numbers = ref([]);
const loading = ref(true);
const saving = ref(false);
const deleting = ref(false);
const testingId = ref(null);
const showToken = ref(false);
const formErrors = ref({});

const dialog = reactive({ open: false, mode: 'create', error: null });
const deleteDialog = reactive({ open: false, number: null });
const snackbar = reactive({ show: false, color: 'success', text: '' });

const emptyForm = () => ({
    id: null, label: '', display_number: '', phone_number_id: '',
    whatsapp_business_account_id: '', app_id: '',
    access_token: '', verify_token: '', api_version: 'v18.0',
    is_active: true, is_primary: false,
});
const form = ref(emptyForm());

onMounted(() => load());

async function load() {
    loading.value = true;
    try {
        const { data } = await BotPhoneNumberService.list();
        numbers.value = data.data;
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = 'Error al cargar: ' + (e.response?.data?.message || e.message);
        snackbar.show = true;
    } finally {
        loading.value = false;
    }
}

function openCreateDialog() {
    form.value = emptyForm();
    formErrors.value = {};
    dialog.mode = 'create';
    dialog.error = null;
    dialog.open = true;
}

function openEditDialog(n) {
    form.value = { ...emptyForm(), ...n, access_token: '' };
    formErrors.value = {};
    dialog.mode = 'edit';
    dialog.error = null;
    dialog.open = true;
}

async function save() {
    saving.value = true;
    formErrors.value = {};
    dialog.error = null;
    try {
        const payload = { ...form.value };
        if (dialog.mode === 'edit' && !payload.access_token) {
            delete payload.access_token;
        }
        if (dialog.mode === 'create') {
            await BotPhoneNumberService.create(payload);
        } else {
            await BotPhoneNumberService.update(form.value.id, payload);
        }
        dialog.open = false;
        await load();
        snackbar.color = 'success';
        snackbar.text = 'Guardado';
        snackbar.show = true;
    } catch (e) {
        if (e.response?.status === 422) {
            formErrors.value = e.response.data.errors || {};
            dialog.error = e.response.data.message || 'Error de validación';
        } else {
            dialog.error = e.response?.data?.message || e.message;
        }
    } finally {
        saving.value = false;
    }
}

function confirmDelete(n) {
    deleteDialog.number = n;
    deleteDialog.open = true;
}

async function doDelete() {
    if (!deleteDialog.number) return;
    deleting.value = true;
    try {
        await BotPhoneNumberService.delete(deleteDialog.number.id);
        deleteDialog.open = false;
        await load();
        snackbar.color = 'success';
        snackbar.text = 'Eliminado';
        snackbar.show = true;
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = e.response?.data?.message || e.message;
        snackbar.show = true;
    } finally {
        deleting.value = false;
    }
}

async function testNumber(n) {
    testingId.value = n.id;
    try {
        const { data } = await BotPhoneNumberService.test(n.id);
        snackbar.color = 'success';
        snackbar.text = `${data.message} - ${data.meta_data?.verified_name || ''}`;
        snackbar.show = true;
    } catch (e) {
        snackbar.color = 'error';
        snackbar.text = e.response?.data?.message || 'Error al probar';
        snackbar.show = true;
    } finally {
        testingId.value = null;
    }
}

function formatDate(iso) {
    return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' });
}
</script>
```

### 7.3 — Integrar al menú de Configuración

En la pantalla `Configuracion.vue` (donde están Webhook, Pusher, Horarios...), agregar item al menú:

```javascript
{ id: 'whatsapp-numbers', title: 'Números de WhatsApp', subtitle: 'Gestiona múltiples números Business', icon: 'mdi-whatsapp' },
```

Renderizar el componente:

```vue
<BotPhoneNumbersTab v-if="activeTab === 'whatsapp-numbers'" />
```

```javascript
import BotPhoneNumbersTab from '@/components/Admin/Configuracion/BotPhoneNumbersTab.vue';
```

---

## Fase 8 — Frontend: selector de número en el editor de flow

En `FlowEditor.vue` (panel de propiedades del flujo, cuando ningún nodo está seleccionado), agregar:

```vue
<v-select v-model="store.currentFlow.bot_phone_id"
          :items="botPhoneOptions"
          item-title="label" item-value="id"
          label="📱 Número de WhatsApp"
          density="compact" variant="outlined"
          hint="Selecciona el número en el que opera este flujo"
          persistent-hint
          :error-messages="!store.currentFlow.bot_phone_id && store.currentFlow.is_active ? ['Requerido para activar el flujo'] : []"
          @update:model-value="store.markAsDirty()" />
```

```javascript
import BotPhoneNumberService from '@/services/BotPhoneNumberService';

const botPhoneOptions = ref([]);

onMounted(async () => {
    try {
        const { data } = await BotPhoneNumberService.list();
        botPhoneOptions.value = data.data
            .filter(n => n.is_active)
            .map(n => ({ id: n.id, label: `${n.label} (${n.display_number})` }));
    } catch (e) {
        console.error('Error al cargar números:', e);
    }
});
```

En el `FlowResource` del backend, exponer `bot_phone_id`:
```php
'bot_phone_id' => $this->bot_phone_id,
```

---

## Fase 9 — Frontend: filtro por número en chat admin

En el chat admin (donde está el filtro por canal WhatsApp/Web), agregar otro filtro:

```vue
<v-btn-toggle v-model="phoneFilter" density="compact" variant="outlined" mandatory>
  <v-btn size="x-small" value="all">Todos los números</v-btn>
  <v-btn v-for="n in activeNumbers" :key="n.id" size="x-small" :value="n.id">
    {{ n.label }}
  </v-btn>
</v-btn-toggle>
```

Y al cargar contactos, agregar `phone_id` al query si está seleccionado:

```javascript
const params = {};
if (channelFilter.value !== 'all') params.channel = channelFilter.value;
if (phoneFilter.value !== 'all') params.bot_phone_id = phoneFilter.value;
const { data } = await ContactosService.list(params);
```

Y en el backend (ContactController o donde se cargue la lista), agregar:

```php
if ($request->filled('bot_phone_id')) {
    $query->whereHas('messages', fn($q) => $q->where('bot_phone_id', $request->bot_phone_id));
}
```

---

## Fase 10 — Verificación

### Backend

```bash
cd Backend
php artisan migrate
# Esperado: 3 nuevas migraciones aplicadas

# Verificar que el número se migró correctamente
php artisan tinker --execute="
\$primary = App\Models\BotPhoneNumber::primary();
echo 'Primary: ' . \$primary->label . ' (' . \$primary->phone_number_id . ')' . PHP_EOL;
echo 'Token configurado: ' . (\$primary->getAccessToken() ? 'SÍ' : 'NO') . PHP_EOL;
echo 'Flows asignados: ' . \$primary->flows()->count() . PHP_EOL;
echo 'Mensajes históricos: ' . \App\Models\Message::where('bot_phone_id', \$primary->id)->count() . PHP_EOL;
"
```

### Funcional

1. **Login admin** → Configuración → Click "Números de WhatsApp"
2. Debe aparecer 1 número: "Principal" con datos migrados de `.env`
3. Click botón "Probar" (mdi-connection) → debe responder con éxito y mostrar `verified_name`
4. Click "Editar" → cambia la etiqueta a "Ventas" → Guardar
5. Click "Agregar número" → llena un segundo número (puede ser ficticio para test)
6. Ve al editor de un flow existente → debe aparecer selector "📱 Número de WhatsApp" preseleccionado al número principal
7. Crea un flow nuevo → intenta activarlo sin elegir número → debe rechazar con mensaje claro
8. Crea otro flow → asígnale "Soporte" → trigger "soporte" → activa
9. Manda mensaje WhatsApp real con palabra "hola" (al primer número) → flow de ventas responde
10. Verifica en chat admin que el contacto tiene el icono/etiqueta del número correcto

### Test multi-número (si tienes 2)

1. Manda "hola" al número de Ventas → responde flow de Ventas
2. Manda "soporte" al número de Soporte → responde flow de Soporte
3. En chat admin filtra por "Ventas" → solo aparecen conversaciones de ese número

---

## Salida final esperada

```
✅ Prompt 10 completado

Backend:
- Migración bot_phone_numbers + columnas bot_phone_id en flows/triggers/messages/executions
- Seeder migró número actual de .env automáticamente: Principal (ID: X)
- Modelo BotPhoneNumber con cifrado de token
- WhatsappWebhookController enruta por phone_number_id
- FlowDispatcher filtra triggers por bot_phone_id (con soporte para globales nullable)
- FlowExecutor::start() acepta y guarda bot_phone_id
- WhatsAppDriver lee token y phone_id del BotPhoneNumber asociado a la ejecución
- BotPhoneNumberController con CRUD + test de conexión

Frontend:
- Servicio BotPhoneNumberService
- Pestaña "Números de WhatsApp" en /admin/configuracion con CRUD completo
- Selector "📱 Número de WhatsApp" en editor de flow (panel propiedades del flujo)
- Validación frontend: no permite activar flow sin número
- Filtro por número en chat admin

Verificación:
- Migración 100% transparente: número actual sigue funcionando: ✓
- Editor de flow muestra selector: ✓
- Test de conexión con Meta funciona: ✓
- Multi-número: 2 flows distintos en 2 números responden correctamente: ✓
- Filtro en chat admin segrega por número: ✓

Hallazgos: [...]

Pendientes (otros prompts):
- Prompt 5: handlers Microsip reales (esperando tu API)
- Mini-Prompt L1.5: limpieza pre-producción
- Mejora futura: permisos consultor-por-número si lo necesitas en el futuro
- Mejora futura: estadísticas por número (mensajes/día, conversion rate, etc.)
```
