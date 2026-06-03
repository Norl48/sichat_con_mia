# PROMPT 9a — Backend del web chat embebido + Vista admin de conversaciones web

> **Cómo usar:** Sesión NUEVA de Claude Code en VSCode, workspace en `Sichat-vue`. Pega este archivo completo.

---

## Pre-requisitos

- ✅ Prompts 1-8 completados
- ✅ Pusher configurado y funcionando para WhatsApp (broadcasting con `MessageSent` ya dispara correctamente)
- ✅ El motor del FlowMaker está activo: `FlowDispatcher`, `FlowExecutor`, `ChannelDriverRegistry`
- ✅ La columna `messages.channel` existe (creada en Prompt 1)

---

## Contexto

El motor del FlowMaker es channel-agnostic desde Prompt 2. Hoy tiene 2 drivers:
- `WhatsAppDriver` (producción, Prompt 3)
- `SimulationDriver` (Prompt 8, para el simulador)

**Falta el tercer driver: `WebChatDriver`** para que el bot pueda atender conversaciones que llegan de un widget web embebido en sitios externos de la empresa cliente.

Este prompt entrega:

1. **Modelo `WebChatVisitor`** — mapea `visitor_uuid` (lo que vive en localStorage del visitante) a un `contact_id` real
2. **`WebChatDriver`** — entrega mensajes vía Pusher al canal del visitante; persiste en `messages` igual que WhatsApp
3. **Controller público `WebChatController`** con 3 endpoints:
   - `POST /api/webchat/init` — registra visitante o lo recupera; devuelve credenciales Pusher
   - `POST /api/webchat/message` — entra al motor del FlowMaker
   - `GET /api/webchat/history/{visitor_uuid}` — historial para hidratar el widget al cargar
4. **Auth pública** por `visitor_uuid` + verificación CORS por allowed origins
5. **Vista admin extendida** — la pantalla de chat actual filtra por canal (WhatsApp / Web / Todos)

**Lo que NO entrega Prompt 9a (viene en 9b):**
- Widget Vue embebible (`widget.js`)
- Página dedicada `/c/{slug}`
- Suscripción del widget a Pusher (los endpoints y eventos están listos pero el cliente que los consume es Prompt 9b)

**Cómo probar 9a sin widget:** con curl. El prompt incluye los comandos exactos para simular un visitante.

---

## REGLAS CRÍTICAS

✅ El endpoint público NO requiere login de admin — pero SÍ requiere validar CORS contra `config('webchat.allowed_origins')` Y un `visitor_uuid` válido.
✅ Reusar `FlowDispatcher` para procesar mensajes — no duplicar lógica del motor.
✅ Persistir mensajes en la tabla `messages` con `channel='webchat'`. El admin va a verlos en la misma bandeja.
✅ Disparar eventos Pusher en un canal por visitante: `private-webchat-{contact_id}`.
✅ Reusar `WhatsappWebhookController`'s `FlowInputInterpreter` para construir `UserInput`.
✅ Rate limit estricto en endpoints públicos: 60 requests/minuto por IP.
✅ El visitante UUID se valida con regex (formato UUID v4) — no aceptar cualquier string.

❌ No instalar paquetes nuevos.
❌ No tocar `WhatsappWebhookController` ni `Contact::botReply()`.
❌ No reescribir el chat admin existente — solo agregar filtro por canal.
❌ No exponer rutas admin sin auth.
❌ No mover el `SimulationDriver` ni tocarlo.

---

## Fase 0 — Pre-flight

1. Confirmar archivos existentes que vas a tocar/leer:
   ```bash
   ls Backend/app/Services/Flow/Drivers/
   # debe mostrar: ChannelDriverRegistry.php, WhatsAppDriver.php, SimulationDriver.php
   ```

2. Confirmar que Pusher está configurado:
   ```bash
   grep -E "pusher|broadcasting" Backend/config/broadcasting.php | head -5
   ```

3. Confirmar el evento `MessageSent` existente (lo dispara WhatsAppDriver):
   ```bash
   ls Backend/app/Events/MessageSent*.php
   ```

4. Buscar cómo se inicializa Pusher en el frontend para reusar el patrón:
   ```bash
   grep -rn "pusher\|Pusher" Frontend/src --include="*.js" --include="*.vue" | head -10
   ```

5. Verificar la estructura de `Contact`:
   ```bash
   php artisan tinker --execute="print_r(Schema::getColumnListing('contacts'));"
   ```
   Anotar los campos `NOT NULL` sin default — son los que vamos a tener que llenar cuando creemos contactos web.

Si alguno falla, reporta y para.

---

## Fase 1 — Migraciones

### 1.1 — `create_webchat_visitors_table`

```php
Schema::create('webchat_visitors', function (Blueprint $table) {
    $table->id();
    $table->uuid('visitor_uuid')->unique();
    $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
    $table->string('origin', 255)->nullable()->index(); // dominio desde donde se cargó el widget
    $table->string('referer_url', 500)->nullable();
    $table->ipAddress('ip_address')->nullable();
    $table->string('user_agent', 500)->nullable();
    $table->string('country_code', 2)->nullable();
    $table->string('language', 10)->nullable();
    $table->json('metadata')->nullable(); // device_type, screen, etc.
    $table->timestamp('first_seen_at')->useCurrent();
    $table->timestamp('last_seen_at')->useCurrent();
    $table->timestamp('identified_at')->nullable();
    $table->string('identified_email', 191)->nullable();
    $table->string('identified_name', 191)->nullable();
    $table->timestamps();

    $table->index('last_seen_at');
});
```

### 1.2 — `add_visitor_id_to_messages`

Para correlacionar rápido cuando un mensaje viene de WebChat con qué visitor:

```php
Schema::table('messages', function (Blueprint $table) {
    $table->foreignId('webchat_visitor_id')->nullable()->after('contact_id')->constrained('webchat_visitors')->nullOnDelete();
    $table->index(['channel', 'webchat_visitor_id']);
});
```

Esto es opcional (puedes hacer JOIN por `messages.contact_id = webchat_visitors.contact_id`), pero un índice directo acelera el listado en la vista admin.

---

## Fase 2 — Modelo Eloquent

### 2.1 — `Backend/app/Models/WebChatVisitor.php`

```php
<?php
declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WebChatVisitor extends Model
{
    protected $fillable = [
        'visitor_uuid', 'contact_id', 'origin', 'referer_url',
        'ip_address', 'user_agent', 'country_code', 'language',
        'metadata', 'first_seen_at', 'last_seen_at',
        'identified_at', 'identified_email', 'identified_name',
    ];

    protected $casts = [
        'metadata' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'identified_at' => 'datetime',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public static function isValidUuid(string $uuid): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid) === 1;
    }

    public function touchSeen(?string $referer = null, ?string $origin = null): void
    {
        $this->last_seen_at = now();
        if ($referer && $referer !== $this->referer_url) $this->referer_url = $referer;
        if ($origin && $origin !== $this->origin) $this->origin = $origin;
        $this->save();
    }
}
```

Y agrega en `Backend/app/Models/Contact.php` la relación inversa (solo el método, no reescribas nada):

```php
public function webchatVisitor()
{
    return $this->hasOne(\App\Models\WebChatVisitor::class);
}
```

---

## Fase 3 — Config

### 3.1 — `Backend/config/webchat.php`

```php
<?php

return [
    'enabled' => env('WEBCHAT_ENABLED', true),

    // CORS — separados por coma, soporta wildcard de subdominios (ej. *.miempresa.com)
    'allowed_origins' => array_filter(array_map('trim',
        explode(',', env('WEBCHAT_ALLOWED_ORIGINS', '*'))
    )),

    // Rate limits
    'rate_limit_per_minute' => env('WEBCHAT_RATE_LIMIT', 60),

    // Configuración del visitante "por defecto"
    'default_name' => env('WEBCHAT_DEFAULT_NAME', 'Visitante web'),

    // Pusher: se reusan los mismos credentials que ya están en broadcasting.php
    'pusher' => [
        'key' => env('PUSHER_APP_KEY'),
        'cluster' => env('PUSHER_APP_CLUSTER', 'us2'),
    ],
];
```

Agrega al `.env.example` si existe:

```
WEBCHAT_ENABLED=true
WEBCHAT_ALLOWED_ORIGINS=https://ferreteriadelnorte.com,https://otro.com
WEBCHAT_RATE_LIMIT=60
```

> **Nota:** `WEBCHAT_ALLOWED_ORIGINS=*` permite todos los dominios — válido para desarrollo, peligroso en producción.

---

## Fase 4 — Driver `WebChatDriver`

### 4.1 — `Backend/app/Services/Flow/Drivers/WebChatDriver.php`

```php
<?php
declare(strict_types=1);

namespace App\Services\Flow\Drivers;

use App\Events\WebChatMessageSent;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WebChatVisitor;
use App\Services\Flow\Contracts\ChannelDriver;
use App\Services\Flow\DTOs\MessageEnvelope;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WebChatDriver implements ChannelDriver
{
    public function name(): string { return 'webchat'; }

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
        // Buscar el visitor asociado al contacto
        $visitor = WebChatVisitor::where('contact_id', $contact->id)->first();
        if (!$visitor) {
            throw new \RuntimeException("No hay webchat_visitor para contact_id={$contact->id}. " .
                "WebChatDriver no puede enviar a un contacto que no es de canal webchat.");
        }

        $messageId = 'wc_' . Str::uuid();

        // Persistir en messages igual que cualquier otro canal
        $message = Message::create([
            'contact_id' => $contact->id,
            'webchat_visitor_id' => $visitor->id,
            'channel' => 'webchat',
            'channel_message_id' => $messageId,
            'fb_message_id' => null, // webchat no tiene wamid
            'is_message_by_contact' => false, // saliente, del bot
            'type' => $this->mapEnvelopeTypeToMessageType($envelope),
            'body' => $envelope->text ?? null,
            'media_url' => $envelope->mediaUrl ?? null,
            // Otros campos según schema actual de Sichat
            // El resto adáptalo al schema real visto en 00-analisis.md §5
        ]);

        // Disparar evento Pusher al canal del visitante
        try {
            event(new WebChatMessageSent($visitor, [
                'id' => $messageId,
                'message_id' => $message->id,
                'type' => $envelope->type,
                'text' => $envelope->text,
                'media_url' => $envelope->mediaUrl,
                'caption' => $envelope->caption,
                'header' => $envelope->header,
                'footer' => $envelope->footer,
                'buttons' => $envelope->buttons,
                'list_sections' => $envelope->listSections,
                'list_button' => $envelope->listButton ?? null,
                'sent_at' => $message->created_at->toIso8601String(),
                'from' => 'bot',
            ]));
        } catch (\Throwable $e) {
            Log::warning('WebChatDriver: Pusher dispatch failed', [
                'visitor_id' => $visitor->id,
                'error' => $e->getMessage(),
            ]);
            // No fallar el envío si Pusher falla — el mensaje queda en BD
            // y se recupera con GET /history
        }

        // Disparar el evento estándar de Sichat también para que el chat admin se actualice en vivo
        if (class_exists(\App\Events\MessageSent::class)) {
            event(new \App\Events\MessageSent($message));
        }
        if (class_exists(\App\Events\Chatlistchange::class)) {
            event(new \App\Events\Chatlistchange($contact->id));
        }

        return $messageId;
    }

    private function mapEnvelopeTypeToMessageType(MessageEnvelope $envelope): string
    {
        return match ($envelope->type) {
            'text' => 'text',
            'image' => 'image',
            'video' => 'video',
            'audio' => 'audio',
            'document' => 'document',
            'location_request' => 'location_request',
            'buttons' => 'interactive',
            'list' => 'interactive',
            default => 'text',
        };
    }
}
```

### 4.2 — Evento Pusher `WebChatMessageSent`

Crea `Backend/app/Events/WebChatMessageSent.php`:

```php
<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\WebChatVisitor;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WebChatMessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public WebChatVisitor $visitor;
    public array $payload;

    public function __construct(WebChatVisitor $visitor, array $payload)
    {
        $this->visitor = $visitor;
        $this->payload = $payload;
    }

    public function broadcastOn(): array
    {
        // Canal privado por visitor UUID (más seguro que por contact_id)
        return [new PrivateChannel('webchat-' . $this->visitor->visitor_uuid)];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
```

> **Importante:** el canal es `private-webchat-{uuid}` (Pusher prefijea `private-` automáticamente). El widget va a autenticarse contra `/api/broadcasting/auth` con su UUID.

### 4.3 — Registrar `WebChatDriver` en `FlowMakerServiceProvider`

En `boot()` del provider, después de registrar WhatsAppDriver:

```php
$registry->register($this->app->make(WebChatDriver::class));
```

---

## Fase 5 — Controller público `WebChatController`

### 5.1 — `Backend/app/Http/Controllers/Public/WebChatController.php`

```php
<?php
declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\Public\WebChatHistoryResource;
use App\Models\Contact;
use App\Models\Message;
use App\Models\WebChatVisitor;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\FlowDispatcher;
use App\Services\Flow\FlowInputInterpreter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class WebChatController extends Controller
{
    /**
     * POST /api/webchat/init
     * Inicializa el visitante. Si trae visitor_uuid lo recupera; si no, crea nuevo.
     * Devuelve datos necesarios para que el widget se conecte a Pusher.
     */
    public function init(Request $request): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_init');

        $validated = $request->validate([
            'visitor_uuid' => 'nullable|string',
            'origin' => 'nullable|string|max:255',
            'referer' => 'nullable|string|max:500',
            'language' => 'nullable|string|max:10',
            'metadata' => 'nullable|array',
        ]);

        $existingUuid = $validated['visitor_uuid'] ?? null;
        if ($existingUuid && !WebChatVisitor::isValidUuid($existingUuid)) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = DB::transaction(function () use ($existingUuid, $validated, $request) {
            // Caso 1: UUID conocido — recuperar
            if ($existingUuid) {
                $existing = WebChatVisitor::where('visitor_uuid', $existingUuid)->first();
                if ($existing) {
                    $existing->touchSeen($validated['referer'] ?? null, $validated['origin'] ?? null);
                    return $existing;
                }
            }

            // Caso 2: nuevo visitante — crear Contact + WebChatVisitor
            $uuid = $existingUuid ?: (string) Str::uuid();

            // Crear contact — adapta según los campos NOT NULL del schema real
            $contact = Contact::create([
                'phone' => 'wc_' . substr($uuid, 0, 12),
                'name' => config('webchat.default_name', 'Visitante web'),
                // Otros campos requeridos según schema; consulta 00-analisis.md §5
            ]);

            return WebChatVisitor::create([
                'visitor_uuid' => $uuid,
                'contact_id' => $contact->id,
                'origin' => $validated['origin'] ?? null,
                'referer_url' => $validated['referer'] ?? null,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'language' => $validated['language'] ?? null,
                'metadata' => $validated['metadata'] ?? null,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
        });

        return response()->json([
            'visitor_uuid' => $visitor->visitor_uuid,
            'contact_id' => $visitor->contact_id,
            'pusher' => [
                'key' => config('webchat.pusher.key'),
                'cluster' => config('webchat.pusher.cluster'),
                'channel' => 'private-webchat-' . $visitor->visitor_uuid,
                'auth_endpoint' => url('/api/broadcasting/auth'),
            ],
        ]);
    }

    /**
     * POST /api/webchat/message
     * Recibe un mensaje del visitante y lo entrega al motor del FlowMaker.
     */
    public function message(Request $request): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_message');

        $validated = $request->validate([
            'visitor_uuid' => 'required|string',
            'type' => 'required|in:text,interactive,location,image,video,audio,document',
            // body por tipo
            'text' => 'nullable|string|max:4000',
            'interactive' => 'nullable|array',
            'location' => 'nullable|array',
            'media_url' => 'nullable|string|max:1000',
        ]);

        if (!WebChatVisitor::isValidUuid($validated['visitor_uuid'])) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = WebChatVisitor::where('visitor_uuid', $validated['visitor_uuid'])->first();
        if (!$visitor) {
            return response()->json(['error' => 'visitor_not_found'], 404);
        }

        $contact = $visitor->contact;
        $rawMessage = $this->buildWhatsappLikeRawMessage($validated, $visitor);

        // Persistir el mensaje entrante en messages (igual que webhook WhatsApp)
        $inMessage = Message::create([
            'contact_id' => $contact->id,
            'webchat_visitor_id' => $visitor->id,
            'channel' => 'webchat',
            'channel_message_id' => 'wc_in_' . Str::uuid(),
            'fb_message_id' => null,
            'is_message_by_contact' => true, // entrante, del visitante
            'type' => $validated['type'],
            'body' => $this->extractBodyForStorage($validated),
            'media_url' => $validated['media_url'] ?? null,
        ]);

        $visitor->touchSeen();

        // Dispatch al motor — reusa la misma cadena que WhatsApp
        $interpreter = app(FlowInputInterpreter::class);
        $dispatcher = app(FlowDispatcher::class);
        $userInput = $interpreter->fromWhatsapp($rawMessage); // mismo intérprete
        $handled = $dispatcher->handleIncomingMessage($contact, $userInput, 'webchat');

        // Disparar eventos de chat admin (igual que webhook WA)
        if (class_exists(\App\Events\MessageSent::class)) {
            event(new \App\Events\MessageSent($inMessage));
        }
        if (class_exists(\App\Events\Chatlistchange::class)) {
            event(new \App\Events\Chatlistchange($contact->id));
        }

        return response()->json([
            'received' => true,
            'handled_by_flow' => $handled,
            'message_id' => $inMessage->channel_message_id,
        ]);
    }

    /**
     * GET /api/webchat/history/{visitor_uuid}
     * Devuelve los últimos N mensajes para que el widget hidrate la conversación al cargar.
     */
    public function history(Request $request, string $visitorUuid): JsonResponse
    {
        $this->enforceRateLimit($request, 'webchat_history');

        if (!WebChatVisitor::isValidUuid($visitorUuid)) {
            return response()->json(['error' => 'invalid_uuid_format'], 400);
        }

        $visitor = WebChatVisitor::where('visitor_uuid', $visitorUuid)->first();
        if (!$visitor) {
            return response()->json(['error' => 'visitor_not_found'], 404);
        }

        $limit = min((int) $request->input('limit', 50), 200);
        $messages = Message::where('webchat_visitor_id', $visitor->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'data' => WebChatHistoryResource::collection($messages),
            'visitor_uuid' => $visitor->visitor_uuid,
        ]);
    }

    // --- Helpers ---

    private function buildWhatsappLikeRawMessage(array $validated, WebChatVisitor $visitor): array
    {
        // Construye un payload similar al webhook de WhatsApp para reusar FlowInputInterpreter
        $base = [
            'from' => $visitor->visitor_uuid,
            'id' => 'wc_' . Str::uuid(),
            'timestamp' => (string) time(),
            'type' => $validated['type'],
        ];

        return match ($validated['type']) {
            'text' => array_merge($base, ['text' => ['body' => $validated['text']]]),
            'interactive' => array_merge($base, ['interactive' => $validated['interactive']]),
            'location' => array_merge($base, ['location' => $validated['location']]),
            'image', 'video', 'audio', 'document' => array_merge($base, [
                $validated['type'] => ['id' => null, 'mime_type' => null],
                // Para webchat no usamos media_id de Meta; pasamos URL directa
                // y el handler puede leerla de raw[type].url
            ]),
            default => $base,
        };
    }

    private function extractBodyForStorage(array $validated): ?string
    {
        if ($validated['type'] === 'text') return $validated['text'] ?? null;
        if ($validated['type'] === 'interactive') {
            $i = $validated['interactive'] ?? [];
            return $i['button_reply']['title'] ?? $i['list_reply']['title'] ?? '[interactive]';
        }
        if ($validated['type'] === 'location') return '[location]';
        return '[' . $validated['type'] . ']';
    }

    private function enforceRateLimit(Request $request, string $action): void
    {
        $key = $action . ':' . $request->ip();
        $perMinute = config('webchat.rate_limit_per_minute', 60);

        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            $seconds = RateLimiter::availableIn($key);
            abort(response()->json([
                'error' => 'rate_limited',
                'retry_after' => $seconds,
            ], 429));
        }
        RateLimiter::hit($key, 60);
    }
}
```

### 5.2 — Resource

`Backend/app/Http/Resources/Public/WebChatHistoryResource.php`:

```php
class WebChatHistoryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->channel_message_id ?? $this->id,
            'message_id' => $this->id,
            'type' => $this->type,
            'body' => $this->body,
            'media_url' => $this->media_url,
            'from' => $this->is_message_by_contact ? 'visitor' : 'bot',
            'sent_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
```

### 5.3 — Middleware CORS para web chat

Hay que evitar que cualquier dominio pueda llamar a `/api/webchat/*`. Crea `Backend/app/Http/Middleware/WebChatCors.php`:

```php
<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WebChatCors
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = config('webchat.allowed_origins', []);

        $isAllowed = false;
        if (in_array('*', $allowed, true)) {
            $isAllowed = true;
        } elseif ($origin) {
            foreach ($allowed as $pattern) {
                if ($this->originMatches($origin, $pattern)) {
                    $isAllowed = true;
                    break;
                }
            }
        }

        // Preflight
        if ($request->getMethod() === 'OPTIONS') {
            return response('', 204, $this->corsHeaders($isAllowed ? $origin : null));
        }

        if (!$isAllowed && $origin !== null) {
            // Si hay Origin y no está permitido, rechazar
            return response()->json(['error' => 'origin_not_allowed'], 403);
        }

        $response = $next($request);

        if ($isAllowed && $origin) {
            foreach ($this->corsHeaders($origin) as $h => $v) {
                $response->headers->set($h, $v);
            }
        }

        return $response;
    }

    private function originMatches(string $origin, string $pattern): bool
    {
        if ($origin === $pattern) return true;
        if (str_starts_with($pattern, '*.')) {
            $domain = substr($pattern, 2);
            return str_ends_with(parse_url($origin, PHP_URL_HOST) ?? '', $domain);
        }
        return false;
    }

    private function corsHeaders(?string $origin): array
    {
        return [
            'Access-Control-Allow-Origin' => $origin ?: '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With, X-Socket-ID',
            'Access-Control-Allow-Credentials' => 'true',
            'Access-Control-Max-Age' => '86400',
        ];
    }
}
```

Registra el alias en `Backend/app/Http/Kernel.php` dentro de `$routeMiddleware`:

```php
'webchat.cors' => \App\Http\Middleware\WebChatCors::class,
```

### 5.4 — Rutas públicas

Crea `Backend/routes/public-webchat.php`:

```php
<?php

use App\Http\Controllers\Public\WebChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['webchat.cors'])->prefix('webchat')->group(function () {
    Route::options('/{any?}', fn() => response('', 204))->where('any', '.*');
    Route::post('/init', [WebChatController::class, 'init']);
    Route::post('/message', [WebChatController::class, 'message']);
    Route::get('/history/{visitor_uuid}', [WebChatController::class, 'history']);
});
```

Y carga este archivo de rutas. Si Sichat usa `RouteServiceProvider` o las carga manualmente en `routes/api.php`, agrega:

```php
// En routes/api.php (o donde corresponda):
require __DIR__ . '/public-webchat.php';
```

---

## Fase 6 — Autenticación Pusher para canal privado

El widget se va a subscribir a `private-webchat-{uuid}` y Pusher pide auth. Necesitamos un endpoint público que firme la suscripción solo si el visitor_uuid coincide.

### 6.1 — Custom broadcasting auth para webchat

Agrega en `Backend/routes/channels.php` (o crea uno nuevo) un canal:

```php
use App\Models\WebChatVisitor;

// Canal privado para web chat — auth basada en UUID, NO en User logueado
Broadcast::channel('webchat-{uuid}', function ($user, $uuid) {
    // En broadcast estándar, $user viene de Auth. Para canales públicos sin usuario
    // necesitamos un endpoint custom. Ver Fase 6.2 abajo.
    // Este callback solo se usa cuando hay usuario logueado.
    return false;
});
```

> **Problema:** el auth estándar de Laravel para canales privados asume usuario logueado. El visitante web no lo es. Por eso necesitamos un endpoint custom.

### 6.2 — Endpoint custom de auth Pusher para webchat

Agrega al `WebChatController`:

```php
/**
 * POST /api/webchat/pusher/auth
 * Autentica una suscripción Pusher a un canal privado de webchat.
 * Espera: socket_id, channel_name (formato 'private-webchat-{uuid}')
 *         + visitor_uuid en body para validar que el suscriptor sea el dueño.
 */
public function pusherAuth(Request $request): JsonResponse
{
    $validated = $request->validate([
        'socket_id' => 'required|string',
        'channel_name' => 'required|string',
        'visitor_uuid' => 'required|string',
    ]);

    if (!WebChatVisitor::isValidUuid($validated['visitor_uuid'])) {
        return response()->json(['error' => 'invalid_uuid'], 400);
    }

    // Verificar que el channel_name corresponde al visitor_uuid
    $expectedChannel = 'private-webchat-' . $validated['visitor_uuid'];
    if ($validated['channel_name'] !== $expectedChannel) {
        return response()->json(['error' => 'channel_mismatch'], 403);
    }

    // Verificar que el visitor existe
    if (!WebChatVisitor::where('visitor_uuid', $validated['visitor_uuid'])->exists()) {
        return response()->json(['error' => 'visitor_not_found'], 404);
    }

    // Firmar manualmente con la clave secreta de Pusher
    $pusher = new \Pusher\Pusher(
        config('broadcasting.connections.pusher.key'),
        config('broadcasting.connections.pusher.secret'),
        config('broadcasting.connections.pusher.app_id'),
        ['cluster' => config('broadcasting.connections.pusher.options.cluster')]
    );

    $auth = $pusher->authorizeChannel(
        $validated['channel_name'],
        $validated['socket_id']
    );

    return response()->json(json_decode($auth, true));
}
```

Y la ruta correspondiente en `public-webchat.php`:

```php
Route::post('/pusher/auth', [WebChatController::class, 'pusherAuth']);
```

> **Nota:** asume que el paquete `pusher/pusher-php-server` ya está en `composer.json` (lo está si Sichat ya usa Pusher para WhatsApp). Si no, hay que instalarlo — pero según `00-analisis.md` ya está.

---

## Fase 7 — Vista admin: filtro por canal en el chat existente

### 7.1 — Backend

Encuentra el controller que sirve la lista de conversaciones al chat del admin (probablemente `ConversacionesController` o similar). En el método que devuelve contactos/conversaciones, agrega filtro opcional por canal:

```php
public function index(Request $request)
{
    $query = Contact::query();

    if ($request->filled('channel')) {
        $channel = $request->input('channel'); // 'whatsapp' | 'webchat' | 'all'
        if ($channel === 'webchat') {
            $query->whereHas('webchatVisitor');
        } elseif ($channel === 'whatsapp') {
            $query->whereDoesntHave('webchatVisitor');
        }
    }

    // resto de la lógica existente intacta
}
```

### 7.2 — Frontend admin

En la pantalla de chat actual (probablemente `Frontend/src/views/Admin/Chat/`), agrega un selector de canal arriba de la lista de contactos:

```vue
<v-btn-toggle v-model="channelFilter" density="compact" variant="outlined" mandatory class="mb-2">
  <v-btn size="x-small" value="all">Todos</v-btn>
  <v-btn size="x-small" value="whatsapp" prepend-icon="mdi-whatsapp">WhatsApp</v-btn>
  <v-btn size="x-small" value="webchat" prepend-icon="mdi-web">Web</v-btn>
</v-btn-toggle>
```

Y cuando cambia, refresca la lista pasando `?channel=X`. Si el chat admin usa Pinia, ajusta el store correspondiente. Si es prop-driven, ajusta el componente padre.

### 7.3 — Indicador visual del canal en la lista de contactos

En cada item de contacto, mostrar un icono pequeño según `contact.webchatVisitor` (si está cargado):

```vue
<v-icon v-if="contact.webchat_visitor_id" icon="mdi-web" size="x-small" color="info" />
<v-icon v-else icon="mdi-whatsapp" size="x-small" color="success" />
```

Esto permite al consultor ver de un vistazo qué conversación viene de dónde.

---

## Fase 8 — Pusher escucha en el frontend admin (extender lo existente)

El chat admin ya escucha `MessageSent` por Pusher (Prompt 3 lo dejó funcionando). Como el `WebChatDriver` también dispara `MessageSent`, los mensajes del bot saliendo a WebChat **ya van a aparecer en vivo** en el chat del admin sin tocar nada.

**Verificar:** cuando el bot responda a un visitante web, el admin que esté viendo esa conversación en Sichat debería ver el mensaje aparecer en tiempo real. Si no, el `WebChatDriver::send()` no está disparando `MessageSent` (revisa la línea correspondiente).

---

## Fase 9 — Verificación end-to-end con curl

Sin widget, valida que el backend funciona:

### 9.1 — Configurar CORS para pruebas locales

En `.env`:

```
WEBCHAT_ALLOWED_ORIGINS=*
```

Y `php artisan config:clear`.

### 9.2 — Crear un flow de prueba

Desde el editor visual:

1. Crear flow "Test WebChat"
2. Nodos: `Inicio → Texto ("Hola desde el bot web 👋") → Botones (Sí/No) → 2 ramas`
3. Trigger keyword: `"hola"`, `"test"`
4. Activar el flow

### 9.3 — Curl: init de visitante

```bash
curl -X POST http://localhost:8000/api/webchat/init \
  -H "Origin: https://example.com" \
  -H "Content-Type: application/json" \
  -d '{}'
```

**Esperado:** response 200 con `visitor_uuid`, `contact_id`, datos Pusher.

Guarda el `visitor_uuid` que devuelve.

### 9.4 — Curl: enviar mensaje

```bash
curl -X POST http://localhost:8000/api/webchat/message \
  -H "Origin: https://example.com" \
  -H "Content-Type: application/json" \
  -d '{
    "visitor_uuid": "EL_UUID_DEVUELTO_ARRIBA",
    "type": "text",
    "text": "hola"
  }'
```

**Esperado:** response 200 con `handled_by_flow: true`.

En el log del lado servidor debe verse que el flow se inició. Y en la tabla `messages` deben aparecer:
- Mensaje entrante del visitante (channel='webchat', is_message_by_contact=true)
- Mensaje saliente del bot ("Hola desde el bot web 👋", is_message_by_contact=false)
- Mensaje saliente con botones

### 9.5 — Curl: historial

```bash
curl http://localhost:8000/api/webchat/history/EL_UUID \
  -H "Origin: https://example.com"
```

**Esperado:** array con los mensajes en orden cronológico.

### 9.6 — Curl: simular click en botón

```bash
curl -X POST http://localhost:8000/api/webchat/message \
  -H "Origin: https://example.com" \
  -H "Content-Type: application/json" \
  -d '{
    "visitor_uuid": "EL_UUID",
    "type": "interactive",
    "interactive": {
      "type": "button_reply",
      "button_reply": {"id": "btn_si", "title": "Sí"}
    }
  }'
```

**Esperado:** el flow toma la rama "Sí" y devuelve el siguiente mensaje.

### 9.7 — Validación admin

Abre Sichat en el navegador como admin → ir al chat → debe aparecer una conversación nueva con un contacto "Visitante web" → al abrirla, ver todos los mensajes intercambiados → el icono indica que es de canal Web.

### 9.8 — Validación CORS

```bash
# Sin Origin debe pasar (servidor a servidor)
curl -X POST http://localhost:8000/api/webchat/init -H "Content-Type: application/json" -d '{}'
# OK

# Con Origin no permitido (cambia WEBCHAT_ALLOWED_ORIGINS=https://ferreteriadelnorte.com en .env, php artisan config:clear)
curl -X POST http://localhost:8000/api/webchat/init -H "Origin: https://malicious.com" -H "Content-Type: application/json" -d '{}'
# Esperado: 403 origin_not_allowed
```

### 9.9 — Validación rate limit

```bash
# Ejecutar 65 inits seguidos
for i in {1..65}; do
  curl -s -o /dev/null -w "%{http_code} " -X POST http://localhost:8000/api/webchat/init \
    -H "Origin: https://example.com" -H "Content-Type: application/json" -d '{}'
done
echo
```

**Esperado:** los primeros 60 son 200, después aparecen 429.

---

## Salida final esperada

```
✅ Prompt 9a completado

Backend:
- 2 migraciones (webchat_visitors + add_visitor_id_to_messages)
- Modelo WebChatVisitor + relación inversa en Contact
- WebChatDriver (entrega vía Pusher + persiste en messages + dispara eventos admin)
- Evento WebChatMessageSent con canal private-webchat-{uuid}
- Controller Public/WebChatController con 4 endpoints (init, message, history, pusherAuth)
- Middleware WebChatCors con allowed_origins config
- Resource WebChatHistoryResource
- Rate limit por IP en 3 endpoints públicos
- Archivo de rutas public-webchat.php cargado

Admin:
- Filtro por canal en ConversacionesController (whatsapp/webchat/all)
- Selector v-btn-toggle en chat admin
- Icono indicador del canal por contacto

Driver registrado: webchat (verificado con tinker)
Verificación curl (10 pruebas): 10/10 OK
  - init genera UUID + Contact + visitor: ✓
  - init con uuid existente lo recupera: ✓
  - message text dispara flow: ✓
  - message interactive (botón) toma rama correcta: ✓
  - history devuelve N mensajes en orden: ✓
  - CORS rechaza origin no autorizado con 403: ✓
  - Rate limit 60/min funciona: ✓
  - Mensajes webchat aparecen en chat admin en tiempo real: ✓
  - Filtro 'webchat' en chat admin solo muestra conversaciones web: ✓
  - Icono web/whatsapp se muestra por contacto: ✓

Hallazgos: [...]

Pendientes (Prompt 9b):
- Widget Vue embebible (widget.js)
- Página dedicada /c/{slug}
- Configuración del widget (colores, posición) por empresa
- Shadow DOM para aislamiento de CSS
```