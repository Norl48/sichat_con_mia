# Prompts para integrar Mercado Pago en Sichat

Replicar la integración que ya tienes en yamii, adaptada a la arquitectura de sichat (handlers separados por tipo de nodo, frontend Vue, FlowResolver con `source_handle`, sin `DraftOrder`/`Pedido` — el carrito vive en `FlowExecution::$cart` y los pedidos en `microsip_documentos`).

Los prompts están pensados para ejecutarse en orden. Cada prompt incluye contexto suficiente para que un agente entienda dónde encaja el cambio sin tener que leer el resto del codebase.

---

## Prompt 1 — Instalar SDK de Mercado Pago

> En el proyecto Sichat (backend Laravel 10, PHP 8.1 — ver `composer.json` en `/Backend`), agrega el SDK oficial de Mercado Pago como dependencia.
>
> Ejecuta:
>
> ```bash
> composer require mercadopago/dx-php
> ```
>
> Verifica que tras la instalación, `vendor/mercadopago/dx-php/` exista y que el namespace `MercadoPago\MercadoPagoConfig` esté autocargable. No agregues ni configures variables `.env` todavía (todas las credenciales vivirán en la tabla `configs`, no en `.env`).
>
> Confirma con `composer show mercadopago/dx-php` y muestra el output.

---

## Prompt 2 — Agregar el tipo de nodo `send_payment_link` al modelo FlowNode

> En el proyecto Sichat, edita el archivo `Backend/app/Models/Flow/FlowNode.php`.
>
> El modelo ya tiene una lista de constantes `TYPE_*` (por ejemplo `TYPE_MESSAGE`, `TYPE_CANCEL_PROCESS`, `TYPE_HANDOFF_HUMAN`) y un método estático `getAllTypes()` que devuelve un array con todos los tipos válidos. Ese array lo usa el validador `UpdateFlowRequest` con `Rule::in(FlowNode::getAllTypes())` para validar `nodes.*.type`, así que cualquier tipo nuevo se debe registrar ahí o el validator lo rechazará.
>
> Cambios exactos:
>
> 1. Después de la constante `public const TYPE_CANCEL_PROCESS = 'cancel_process';`, agrega:
>
>    ```php
>    public const TYPE_SEND_PAYMENT_LINK = 'send_payment_link';
>    ```
>
> 2. Dentro del array que devuelve `getAllTypes()`, agrégalo justo después de `self::TYPE_CANCEL_PROCESS`:
>
>    ```php
>    self::TYPE_SEND_PAYMENT_LINK,
>    ```
>
> No toques nada más del archivo.

---

## Prompt 3 — Crear la migración de `payment_attempts`

> En Sichat, crea una nueva migración para registrar los intentos de pago de Mercado Pago.
>
> La tabla `payment_attempts` debe atar cada intento a un contacto (`contact_id`) y a una ejecución del flow (`flow_execution_id`) — porque en sichat el ciclo de pago es: el handler `send_payment_link` pausa la ejecución, y cuando llega el webhook tenemos que despertar exactamente esa ejecución. Las tablas `contacts` y `flow_executions` ya existen.
>
> Crea el archivo `Backend/database/migrations/{timestamp_actual}_create_payment_attempts_table.php` con este contenido:
>
> ```php
> <?php
>
> use Illuminate\Database\Migrations\Migration;
> use Illuminate\Database\Schema\Blueprint;
> use Illuminate\Support\Facades\Schema;
>
> return new class extends Migration
> {
>     public function up(): void
>     {
>         Schema::create('payment_attempts', function (Blueprint $table) {
>             $table->id();
>             $table->string('provider', 30)->default('mercadopago');
>             $table->string('external_reference', 80)->unique(); // mp_<uuid>
>             $table->string('preference_id', 80)->nullable();
>             $table->string('init_point', 800)->nullable();
>             $table->decimal('amount', 12, 2);
>             $table->string('currency', 8)->default('MXN');
>             $table->string('status', 30)->default('pending'); // pending|approved|rejected|cancelled|charged_back|expired
>             $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
>             $table->foreignId('flow_execution_id')->nullable()->constrained('flow_executions')->nullOnDelete();
>             $table->unsignedBigInteger('flow_node_id')->nullable();
>             $table->json('payload')->nullable(); // metadata extra (titulo, descripcion, labels aprobado/rechazado, mp_payment_id)
>             $table->timestamps();
>
>             $table->index(['contact_id', 'status']);
>             $table->index(['flow_execution_id', 'status']);
>             $table->index('preference_id');
>         });
>     }
>
>     public function down(): void
>     {
>         Schema::dropIfExists('payment_attempts');
>     }
> };
> ```
>
> Después corre `php artisan migrate` para aplicarla.

---

## Prompt 4 — Crear el modelo `PaymentAttempt`

> En Sichat, crea `Backend/app/Models/PaymentAttempt.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Models;
>
> use App\Models\Flow\FlowExecution;
> use Illuminate\Database\Eloquent\Model;
> use Illuminate\Database\Eloquent\Relations\BelongsTo;
>
> class PaymentAttempt extends Model
> {
>     protected $fillable = [
>         'provider',
>         'external_reference',
>         'preference_id',
>         'init_point',
>         'amount',
>         'currency',
>         'status',
>         'contact_id',
>         'flow_execution_id',
>         'flow_node_id',
>         'payload',
>     ];
>
>     protected $casts = [
>         'payload' => 'array',
>         'amount' => 'decimal:2',
>     ];
>
>     public const STATUS_PENDING = 'pending';
>     public const STATUS_APPROVED = 'approved';
>     public const STATUS_REJECTED = 'rejected';
>     public const STATUS_CANCELLED = 'cancelled';
>     public const STATUS_CHARGED_BACK = 'charged_back';
>     public const STATUS_EXPIRED = 'expired';
>
>     public function contact(): BelongsTo
>     {
>         return $this->belongsTo(Contact::class);
>     }
>
>     public function flowExecution(): BelongsTo
>     {
>         return $this->belongsTo(FlowExecution::class);
>     }
> }
> ```

---

## Prompt 5 — Crear el servicio `MercadoPagoService`

> En Sichat, crea `Backend/app/Services/Pagos/MercadoPagoService.php`. Es una adaptación del `MercadoPagoService` que existe en yamii (en `app/Http/Pagos/MercadoPagoService.php`) pero leyendo el access token de la tabla `configs` (key `mercado_access_token`) en lugar de `.env`, porque en sichat toda la configuración se persiste en BD vía `ConfiguracionController` (no toca el `.env`, salvo para algunas keys legacy).
>
> Contenido:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Pagos;
>
> use App\Models\Config;
> use MercadoPago\Client\Preference\PreferenceClient;
> use MercadoPago\MercadoPagoConfig;
>
> class MercadoPagoService
> {
>     public function __construct(?string $accessToken = null)
>     {
>         $token = $accessToken ?? $this->resolveAccessToken();
>         MercadoPagoConfig::setAccessToken($token);
>         if (app()->environment('local')) {
>             MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::LOCAL);
>         }
>     }
>
>     /**
>      * Crea una preferencia y devuelve preference_id + init_point (o sandbox_init_point
>      * si el token es de pruebas, prefijo TEST-).
>      *
>      * $item esperado: ['title' => string, 'quantity' => int, 'unit_price' => float, 'currency_id' => 'MXN'].
>      * $params soporta 'reference_id' (se manda como external_reference) y cualquier
>      * otra cosa que quieras ver en metadata del pago.
>      */
>     public function createPreferenceWithId(array $item, array $params = []): array
>     {
>         $client = new PreferenceClient();
>
>         $preference = $client->create([
>             'items' => [$item],
>             'metadata' => $params,
>             'external_reference' => $params['reference_id'] ?? null,
>             'notification_url' => url('/webhook/mercadopago'),
>             'back_urls' => [
>                 'success' => url('/'),
>                 'failure' => url('/'),
>                 'pending' => url('/'),
>             ],
>         ]);
>
>         $isSandbox = str_starts_with((string) $this->resolveAccessToken(), 'TEST-');
>
>         return [
>             'preference_id' => $preference->id,
>             'init_point' => $isSandbox ? $preference->sandbox_init_point : $preference->init_point,
>         ];
>     }
>
>     private function resolveAccessToken(): string
>     {
>         $row = Config::where('key', 'mercado_access_token')->first();
>         return $row?->value ? trim((string) $row->value) : '';
>     }
> }
> ```
>
> Notas importantes:
>
> - El método `createPreferenceWithId` es idéntico al de yamii salvo que el `notification_url` apunta a `/webhook/mercadopago` (la ruta que crearemos en `routes/web.php`) y los `back_urls` apuntan a `/` porque sichat no tiene una ruta `dashboard` con nombre.
> - No leer `env('MERCADOPAGO_ACCESS_TOKEN')` — todo va por `Config`.

---

## Prompt 6 — Crear el handler del nodo `send_payment_link`

> Contexto crítico de la arquitectura de sichat (lee esto antes de escribir nada):
>
> - Cada tipo de nodo tiene su propio handler en `Backend/app/Services/Flow/Handlers/`, extendiendo `BaseNodeHandler`. Cada handler implementa `type(): string` (devuelve la constante `FlowNode::TYPE_*`) y `handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult`.
> - `HandlerResult` tiene las acciones: `advance(sourceHandle)`, `waitInput()`, `pauseUntil(DateTimeInterface)`, `complete()`, `cancel(reason)`, `jump(nodeId)`, `handoff(reason)`. Ramificar a una rama específica se hace con `HandlerResult::advance(sourceHandle: 'algo')` y el `FlowResolver` matchea el `source_handle` contra los edges salientes.
> - El carrito vive en `$execution->cart` (array con `items` y `total`). El total se calcula desde ahí. En sichat **no hay** `DraftOrder` ni `Pedido` como en yamii.
> - Para pausar la ejecución mientras esperamos el webhook usamos `HandlerResult::pauseUntil(now()->addMinutes(N))`. Cuando el webhook llegue (Prompt 9), actualizará el `PaymentAttempt`, despertará la ejecución y la continuará con un `UserInput` sintético cuyo `selectionId` será `'approved'` o `'rejected'`. El handler, al recibir ese input, sabrá ramificar.
> - El handler de pago tiene que cubrir dos llamadas: (a) la primera vez (`$input === null`): crea preferencia, guarda `PaymentAttempt`, envía mensaje con el link al cliente y pausa. (b) Cuando lo despierta el webhook (`$input !== null` con `selectionId in ['approved','rejected']`): devuelve `advance(sourceHandle: $input->selectionId)`.
>
> Crea `Backend/app/Services/Flow/Handlers/SendPaymentLinkNodeHandler.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Flow\Handlers;
>
> use App\Models\Flow\FlowExecution;
> use App\Models\Flow\FlowNode;
> use App\Models\PaymentAttempt;
> use App\Services\Flow\DTOs\HandlerResult;
> use App\Services\Flow\DTOs\MessageEnvelope;
> use App\Services\Flow\DTOs\UserInput;
> use App\Services\Pagos\MercadoPagoService;
> use Illuminate\Support\Facades\Log;
> use Illuminate\Support\Str;
>
> /**
>  * Genera una preferencia de Mercado Pago para el total del carrito, le envia
>  * el link al cliente y pausa la ejecucion hasta que el webhook resuelva el
>  * pago. Salidas: 'approved' (pago aprobado) | 'rejected' (rechazado/cancelado/expirado).
>  */
> class SendPaymentLinkNodeHandler extends BaseNodeHandler
> {
>     public function type(): string
>     {
>         return FlowNode::TYPE_SEND_PAYMENT_LINK;
>     }
>
>     public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
>     {
>         // Segunda entrada: nos despierta el webhook con un input sintetico cuyo
>         // selectionId indica el resultado. Ramificamos y salimos.
>         if ($input !== null && in_array($input->selectionId, ['approved', 'rejected'], true)) {
>             return HandlerResult::advance(sourceHandle: $input->selectionId);
>         }
>
>         $payload = $node->payload ?? [];
>         $cart = $execution->cart ?? [];
>         $total = (float) ($cart['total'] ?? 0);
>
>         if ($total <= 0) {
>             $this->sendOrFailText($execution, $node, 'No hay un total a cobrar (carrito vacio).');
>             return HandlerResult::advance(sourceHandle: 'rejected');
>         }
>
>         $description = trim((string) ($payload['description'] ?? '')) ?: 'Pedido Sichat';
>         $pauseMinutes = max(1, (int) ($payload['pause_minutes'] ?? 30));
>         $reference = 'mp_' . Str::uuid();
>
>         try {
>             $mp = app(MercadoPagoService::class);
>             $pref = $mp->createPreferenceWithId([
>                 'title' => $description,
>                 'quantity' => 1,
>                 'unit_price' => $total,
>                 'currency_id' => 'MXN',
>             ], ['reference_id' => $reference]);
>         } catch (\Throwable $e) {
>             Log::error('payment.mp_preference_failed', [
>                 'flow_execution_id' => $execution->id,
>                 'node_id' => $node->id,
>                 'error' => $e->getMessage(),
>             ]);
>             $this->sendOrFailText($execution, $node, 'Error al generar el link de pago. Intentalo mas tarde.');
>             return HandlerResult::advance(sourceHandle: 'rejected');
>         }
>
>         PaymentAttempt::create([
>             'provider' => 'mercadopago',
>             'external_reference' => $reference,
>             'preference_id' => $pref['preference_id'],
>             'init_point' => $pref['init_point'],
>             'amount' => $total,
>             'currency' => 'MXN',
>             'status' => PaymentAttempt::STATUS_PENDING,
>             'contact_id' => $execution->contact_id,
>             'flow_execution_id' => $execution->id,
>             'flow_node_id' => $node->id,
>             'payload' => [
>                 'description' => $description,
>                 'approved_label' => $payload['approved_label'] ?? 'approved',
>                 'rejected_label' => $payload['rejected_label'] ?? 'rejected',
>             ],
>         ]);
>
>         $text = "Puedes realizar tu pago aqui:\n{$pref['init_point']}";
>         $this->sendOrFailText($execution, $node, $text);
>
>         return HandlerResult::pauseUntil(
>             now()->addMinutes($pauseMinutes),
>             contextPatch: ['waiting_payment_reference' => $reference],
>         );
>     }
>
>     private function sendOrFailText(FlowExecution $execution, FlowNode $node, string $text): void
>     {
>         $envelope = MessageEnvelope::text($text);
>         $messageId = $this->sendOrFail($execution, $node, $envelope);
>         $this->tracker->recordSent($execution, $node, $envelope, $messageId);
>     }
> }
> ```
>
> Importante:
>
> - El campo `selectionId` ya existe en el DTO `UserInput`: cuando el cliente aprieta un botón de WhatsApp, ahí llega el id del botón. Lo reusamos: el coordinator del webhook fabricará un `UserInput` con `selectionId='approved'` o `'rejected'`.
> - `pause_minutes` configurable en el payload (default 30) para que el TTL no sea hardcoded.
> - Si el SDK falla (token mal, red), enviamos el mensaje de error y ramificamos por `'rejected'` para que el flow continúe en lugar de morir.

---

## Prompt 7 — Registrar el handler en `FlowMakerServiceProvider`

> En Sichat, edita `Backend/app/Providers/FlowMakerServiceProvider.php`. Ese archivo tiene un array `$handlers` dentro del método `boot()` donde se enlistan todos los handlers que se registran en el `FlowIntegrationService`.
>
> Cambios:
>
> 1. Agrega el `use` arriba del archivo (en orden alfabético dentro de los `use App\Services\Flow\Handlers\...`):
>
>    ```php
>    use App\Services\Flow\Handlers\SendPaymentLinkNodeHandler;
>    ```
>
> 2. Dentro del array `$handlers` (justo después de `CancelProcessNodeHandler::class,`), agrega:
>
>    ```php
>    SendPaymentLinkNodeHandler::class,
>    ```
>
> No toques los handlers de Microsip ni el resto del provider.

---

## Prompt 8 — Crear el middleware de verificación HMAC del webhook

> En Sichat, crea `Backend/app/Http/Middleware/MercadoPagoWebHookVerification.php`. Es una adaptación 1:1 del middleware homólogo en yamii (`app/Http/Middleware/MercadoPagoWebHookVerification.php`), salvo que lee el `notification_token` de la tabla `configs` (key `mercado_notification_token`).
>
> El middleware valida:
>
> - Headers `x-signature` (formato `ts=...,v1=...`) y `x-request-id`.
> - Body con `data.id`.
> - Calcula `hash_hmac('sha256', "id:$dataID;request-id:$xRequestId;ts:$ts;", $notificationToken)` y lo compara con el `v1` recibido usando `hash_equals`.
>
> Contenido:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Middleware;
>
> use App\Models\Config;
> use Closure;
> use Illuminate\Http\Request;
> use Symfony\Component\HttpFoundation\Response;
>
> class MercadoPagoWebHookVerification
> {
>     public function handle(Request $request, Closure $next): Response
>     {
>         $xSignature = (string) $request->header('x-signature', '');
>         $xRequestId = (string) $request->header('x-request-id', '');
>         $dataID = (string) $request->input('data.id', '');
>
>         if ($xSignature === '' || $xRequestId === '' || $dataID === '') {
>             return response()->json(['message' => 'No autorizado.'], 401);
>         }
>
>         $ts = null;
>         $hash = null;
>         foreach (explode(',', $xSignature) as $part) {
>             $kv = explode('=', $part, 2);
>             if (count($kv) !== 2) {
>                 continue;
>             }
>             [$k, $v] = array_map('trim', $kv);
>             if ($k === 'ts') $ts = $v;
>             elseif ($k === 'v1') $hash = $v;
>         }
>
>         $notificationToken = (string) optional(
>             Config::where('key', 'mercado_notification_token')->first()
>         )->value;
>
>         if ($ts === null || $hash === null || $notificationToken === '') {
>             return response()->json(['message' => 'No autorizado.'], 401);
>         }
>
>         $manifest = "id:{$dataID};request-id:{$xRequestId};ts:{$ts};";
>         $sha = hash_hmac('sha256', $manifest, $notificationToken);
>
>         if (! hash_equals($sha, $hash)) {
>             return response()->json(['message' => 'No autorizado.'], 401);
>         }
>
>         return $next($request);
>     }
> }
> ```
>
> Después regístralo en `Backend/app/Http/Kernel.php` dentro del array `$routeMiddleware` (o `$middlewareAliases` si Laravel ya lo renombró), con el alias `mp.webhook`:
>
> ```php
> 'mp.webhook' => \App\Http\Middleware\MercadoPagoWebHookVerification::class,
> ```

---

## Prompt 9 — Crear el coordinator del webhook

> Contexto: cuando llega un webhook de Mercado Pago, hay que:
>
> 1. Buscar el `PaymentAttempt` por `external_reference` (o por `preference_id` como fallback — algunos webhooks de Checkout Pro no traen `external_reference`).
> 2. Actualizar su `status`.
> 3. Si está atado a una `flow_execution` que sigue **paused** o **awaiting_input**, despertarla llamando a `FlowExecutor::continueWith()` con un `UserInput` sintético cuyo `selectionId` sea `'approved'` (si status=approved) o `'rejected'` (en cualquier otro caso terminal: rejected/cancelled/charged_back). Eso hace que el `SendPaymentLinkNodeHandler` ramifique correctamente (ver Prompt 6).
>
> Crea `Backend/app/Services/Pagos/PaymentWebhookCoordinator.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Pagos;
>
> use App\Models\Flow\FlowExecution;
> use App\Models\PaymentAttempt;
> use App\Services\Flow\DTOs\UserInput;
> use App\Services\Flow\FlowExecutor;
> use Illuminate\Support\Facades\Log;
>
> class PaymentWebhookCoordinator
> {
>     public function __construct(private FlowExecutor $executor) {}
>
>     /**
>      * @param string $externalReference     uuid local (mp_<uuid>) o null si no vino
>      * @param string|null $preferenceId     fallback para Checkout Pro
>      * @param string $mpStatus              status crudo de mp (approved|rejected|...)
>      * @param array  $extra                 metadata extra para guardar en payload
>      */
>     public function process(?string $externalReference, ?string $preferenceId, string $mpStatus, array $extra = []): ?PaymentAttempt
>     {
>         $attempt = null;
>         if ($externalReference !== null && $externalReference !== '') {
>             $attempt = PaymentAttempt::where('external_reference', $externalReference)->first();
>         }
>         if ($attempt === null && $preferenceId !== null && $preferenceId !== '') {
>             $attempt = PaymentAttempt::where('preference_id', $preferenceId)->first();
>         }
>         if ($attempt === null) {
>             Log::warning('payment.webhook.attempt_not_found', [
>                 'external_reference' => $externalReference,
>                 'preference_id' => $preferenceId,
>             ]);
>             return null;
>         }
>
>         $newStatus = $this->mapStatus($mpStatus);
>         $payload = $attempt->payload ?? [];
>         $payload = array_replace($payload, ['mp_status' => $mpStatus, 'mp_extra' => $extra]);
>
>         $attempt->update([
>             'status' => $newStatus,
>             'payload' => $payload,
>         ]);
>
>         $this->resumeFlowIfWaiting($attempt, $newStatus);
>
>         return $attempt;
>     }
>
>     private function mapStatus(string $mpStatus): string
>     {
>         return match ($mpStatus) {
>             'approved' => PaymentAttempt::STATUS_APPROVED,
>             'rejected' => PaymentAttempt::STATUS_REJECTED,
>             'cancelled' => PaymentAttempt::STATUS_CANCELLED,
>             'charged_back', 'refunded' => PaymentAttempt::STATUS_CHARGED_BACK,
>             default => PaymentAttempt::STATUS_PENDING,
>         };
>     }
>
>     private function resumeFlowIfWaiting(PaymentAttempt $attempt, string $status): void
>     {
>         if ($attempt->flow_execution_id === null) {
>             return;
>         }
>         if (!in_array($status, [
>             PaymentAttempt::STATUS_APPROVED,
>             PaymentAttempt::STATUS_REJECTED,
>             PaymentAttempt::STATUS_CANCELLED,
>             PaymentAttempt::STATUS_CHARGED_BACK,
>         ], true)) {
>             return; // pendiente; nada que hacer
>         }
>
>         $execution = FlowExecution::find($attempt->flow_execution_id);
>         if ($execution === null) {
>             return;
>         }
>         if (!in_array($execution->status, [FlowExecution::STATUS_PAUSED, FlowExecution::STATUS_AWAITING_INPUT, FlowExecution::STATUS_ACTIVE], true)) {
>             Log::info('payment.webhook.execution_not_resumable', [
>                 'execution_id' => $execution->id,
>                 'status' => $execution->status,
>             ]);
>             return;
>         }
>
>         // Reactivamos primero (continueWith exige active|awaiting_input)
>         $execution->status = FlowExecution::STATUS_ACTIVE;
>         $execution->paused_until = null;
>         $execution->save();
>
>         $selection = $status === PaymentAttempt::STATUS_APPROVED ? 'approved' : 'rejected';
>         $input = new UserInput(
>             kind: UserInput::KIND_SELECTION,
>             selectionId: $selection,
>             raw: ['source' => 'mercadopago_webhook', 'attempt_id' => $attempt->id],
>         );
>
>         try {
>             $this->executor->continueWith($execution, $input);
>         } catch (\Throwable $e) {
>             Log::error('payment.webhook.resume_failed', [
>                 'execution_id' => $execution->id,
>                 'attempt_id' => $attempt->id,
>                 'error' => $e->getMessage(),
>             ]);
>         }
>     }
> }
> ```
>
> Notas:
>
> - Antes de pegar este archivo, abre `Backend/app/Services/Flow/DTOs/UserInput.php` y verifica que existan las constantes `KIND_SELECTION` y `KIND_UNKNOWN` y los parámetros `selectionId` y `raw` en el constructor. Si la firma del DTO es distinta, **ajusta la llamada `new UserInput(...)`** para que coincida (no inventes parámetros que no existan).
> - Si `KIND_SELECTION` no existe pero sí algo como `KIND_BUTTON` o `KIND_INTERACTIVE`, usa esa.

---

## Prompt 10 — Crear el controller del webhook y registrar la ruta

> En Sichat, crea `Backend/app/Http/Controllers/PaymentWebhookController.php`. Es la versión sichat del `PaymentWebhookController` que existe en yamii. Pasos del handle:
>
> 1. Loguear el payload completo (canal `operations` si existe, si no `default`).
> 2. Si `type !== 'payment'` o no hay `data.id`, responder 200 con `{status: 'ignored'}` (MP no reintenta los 200, así que descartar es seguro).
> 3. Setear el access token de MP desde `Config::where('key', 'mercado_access_token')`.
> 4. Pedir el `Payment` por SDK con el `data.id`.
> 5. Resolver `external_reference` del payment; si no viene, intentar `preference_id` o `order.preference_id`.
> 6. Llamar al `PaymentWebhookCoordinator::process()`.
>
> Contenido:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Controllers;
>
> use App\Models\Config;
> use App\Services\Pagos\PaymentWebhookCoordinator;
> use Illuminate\Http\JsonResponse;
> use Illuminate\Http\Request;
> use Illuminate\Support\Facades\Log;
> use MercadoPago\Client\Payment\PaymentClient;
> use MercadoPago\MercadoPagoConfig;
>
> class PaymentWebhookController extends Controller
> {
>     public function __construct(private PaymentWebhookCoordinator $coordinator) {}
>
>     public function handle(Request $request): JsonResponse
>     {
>         $type = $request->input('type') ?? $request->input('topic');
>         $paymentId = $request->input('data.id') ?? $request->input('id');
>
>         Log::info('payment.webhook_received', [
>             'type' => $type,
>             'payment_id' => $paymentId,
>             'payload' => $request->all(),
>         ]);
>
>         if ($type !== 'payment' || !$paymentId) {
>             return response()->json(['status' => 'ignored']);
>         }
>
>         try {
>             $accessToken = trim((string) optional(Config::where('key', 'mercado_access_token')->first())->value);
>             if ($accessToken === '') {
>                 Log::warning('payment.webhook.no_access_token');
>                 return response()->json(['status' => 'ignored_no_token']);
>             }
>             MercadoPagoConfig::setAccessToken($accessToken);
>             if (app()->environment('local')) {
>                 MercadoPagoConfig::setRuntimeEnviroment(MercadoPagoConfig::LOCAL);
>             }
>
>             $payment = (new PaymentClient())->get((int) $paymentId);
>
>             $status = $payment->status ?? 'pending';
>             $referenceId = $payment->external_reference ?? null;
>             $preferenceId = $payment->preference_id ?? ($payment->order->preference_id ?? ($payment->order->id ?? null));
>
>             $attempt = $this->coordinator->process(
>                 externalReference: $referenceId,
>                 preferenceId: $preferenceId !== null ? (string) $preferenceId : null,
>                 mpStatus: (string) $status,
>                 extra: ['mp_payment_id' => $paymentId],
>             );
>
>             return response()->json(['status' => $attempt ? 'ok' : 'ignored']);
>         } catch (\Throwable $e) {
>             Log::error('payment.webhook_error', [
>                 'payment_id' => $paymentId,
>                 'error' => $e->getMessage(),
>             ]);
>             return response()->json(['status' => 'error'], 200);
>         }
>     }
> }
> ```
>
> Después, en `Backend/routes/web.php`, agrega la ruta (al lado de la del webhook de WhatsApp que ya existe ahí):
>
> ```php
> use App\Http\Controllers\PaymentWebhookController;
>
> Route::post('/webhook/mercadopago', [PaymentWebhookController::class, 'handle'])
>     ->middleware('mp.webhook');
> ```
>
> Si estás en local probando con el sandbox de MP y la firma HMAC te bloquea, comenta temporalmente `->middleware('mp.webhook')`, pero asegúrate de re-habilitarlo antes de producción.

---

## Prompt 11 — Agregar el nodo al catálogo del FlowBuilder (backend)

> En Sichat, edita `Backend/app/Http/Controllers/Admin/FlowBuilderController.php`. El método privado `buildNodeCatalog()` devuelve el array de categorías que consume el frontend para pintar la paleta de nodos y resolver iconos/colores.
>
> Agrega una nueva categoría **"Pagos"** justo antes de la categoría `'Microsip'` (que es la última del array antes del `];` final). El nuevo bloque es:
>
> ```php
> [
>     'category' => 'Pagos',
>     'color' => '#16a34a',
>     'nodes' => [
>         [
>             'type' => FlowNode::TYPE_SEND_PAYMENT_LINK,
>             'label' => 'Link de pago',
>             'icon' => 'mdi-credit-card-outline',
>             'defaultPayload' => [
>                 'description' => 'Pedido Sichat',
>                 'approved_label' => 'approved',
>                 'rejected_label' => 'rejected',
>                 'pause_minutes' => 30,
>             ],
>         ],
>     ],
> ],
> ```

---

## Prompt 12 — Validar el payload del nodo en `NodePayloadValidator`

> En Sichat, edita `Backend/app/Services/Flow/Validation/NodePayloadValidator.php`. Ese validador corre antes de persistir un flujo (en `FlowBuilderController::update`) y bloquea en el editor lo que reventaría en runtime.
>
> Cambios:
>
> 1. Dentro del `match` de `validateByType`, agrega antes del `default`:
>
>    ```php
>    FlowNode::TYPE_SEND_PAYMENT_LINK => self::validatePaymentLink($payload),
>    ```
>
> 2. Al final de la clase (antes del `private static function filledString`), agrega:
>
>    ```php
>    /**
>     * @param array<string, mixed> $payload
>     * @return array<int, string>
>     */
>    private static function validatePaymentLink(array $payload): array
>    {
>        $errors = [];
>        if (!self::filledString($payload['description'] ?? null)) {
>            $errors[] = 'El link de pago requiere una descripcion.';
>        }
>        $pause = $payload['pause_minutes'] ?? 30;
>        if (!is_numeric($pause) || (int) $pause < 1) {
>            $errors[] = 'El tiempo de espera (pause_minutes) debe ser >= 1.';
>        }
>        return $errors;
>    }
>    ```

---

## Prompt 13 — Backend: leer y guardar configuración de Mercado Pago

> En Sichat, edita `Backend/app/Http/Controllers/ConfiguracionController.php`. Ese controller centraliza el panel de configuración global. Las credenciales de MP irán en la tabla `configs` (no en `.env`), bajo las keys `mercado_access_token` y `mercado_notification_token`. La URL del webhook es derivada (no se guarda).
>
> Cambios:
>
> 1. En el método estático `get()`:
>
>    - En el array que se pasa a `whereIn('key', [...])`, agrega al final:
>
>      ```php
>      'mercado_access_token',
>      'mercado_notification_token',
>      ```
>
>    - En el array de respuesta `$data`, agrega un nuevo bloque (puede ir después de `'CONFIG_MICROSIP'`):
>
>      ```php
>      'MERCADO_PAGO' => [
>          'mercado_access_token' => $configs->get('mercado_access_token', ''),
>          'mercado_notification_token' => $configs->get('mercado_notification_token', ''),
>          'webhook_url' => url('/webhook/mercadopago'),
>      ],
>      ```
>
> 2. Agrega un nuevo método público en la misma clase (puede ir junto a `saveConfigMicrosip`):
>
>    ```php
>    public function saveMercadoPagoSettings(Request $request)
>    {
>        $validated = $request->validate([
>            'mercado_access_token' => 'required|string',
>            'mercado_notification_token' => 'required|string',
>        ]);
>
>        foreach ($validated as $key => $value) {
>            \DB::table('configs')->updateOrInsert(
>                ['key' => $key],
>                ['value' => $value],
>            );
>        }
>
>        return ApiResponse::response('success', 'Configuracion de Mercado Pago guardada correctamente', [], 200);
>    }
>    ```
>
> 3. Registra la ruta en `Backend/routes/Admin/RoutesConfiguracion.php`, junto a las demás `/configuracion/save*`:
>
>    ```php
>    Route::post('/configuracion/saveMercadoPago', [ConfiguracionController::class, 'saveMercadoPagoSettings']);
>    ```

---

## Prompt 14 — Frontend: agregar método al `ConfiguracionService`

> En Sichat, edita `Frontend/src/services/ConfiguracionService.js`. Agrega un nuevo método al objeto exportado (puede ir al final, antes del cierre `}`):
>
> ```js
> saveMercadoPagoSettings(data) {
>     return axios.post('/configuracion/saveMercadoPago', data)
> },
> ```

---

## Prompt 15 — Frontend: agregar la tab "Mercado Pago" en Configuración

> En Sichat, edita `Frontend/src/views/Admin/Configuracion.vue`. Ese archivo tiene un sistema de tabs (`v-tabs` + `v-window` + `v-window-item`). Hay que agregar una nueva tab para Mercado Pago siguiendo el mismo patrón que usa la tab `api-microsip` (que carga datos de `response.data.dataset.MICROSIP` y los guarda con `ConfiguracionService.saveApiMicrosipSettings`).
>
> Cambios (en orden):
>
> 1. Dentro del `computed(tabs)`, agrega una nueva entrada **antes de la entrada de `'licencia'`** (que es la última que hace `push`):
>
>    ```js
>    list.push({ value: 'mercadopago', label: 'Mercado Pago', icon: 'mdi-credit-card-outline', description: 'Credenciales del checkout y webhook' });
>    ```
>
>    (Va siempre, no dentro del `if (env.AGENTE_DE_VENTAS)`.)
>
> 2. Junto a `const API_MICROSIP = ref({...})`, agrega un nuevo ref:
>
>    ```js
>    const MERCADO_PAGO = ref({
>        mercado_access_token: '',
>        mercado_notification_token: '',
>        webhook_url: '',
>    })
>    ```
>
> 3. Dentro de `loadConfigurationData`, después de la línea `API_MICROSIP.value = response.data.dataset.MICROSIP`, agrega:
>
>    ```js
>    if (response.data.dataset.MERCADO_PAGO) {
>        MERCADO_PAGO.value = response.data.dataset.MERCADO_PAGO
>    }
>    ```
>
> 4. Junto a `const saveApiMicrosipSettings = async () => {...}`, agrega:
>
>    ```js
>    const form_mp = ref(null)
>    const saveMercadoPagoSettings = async () => {
>        const { valid } = await form_mp.value.validate()
>        if (!valid) return
>        const confirm = await showConfirmDialog('¿Guardar las credenciales de Mercado Pago?')
>        if (!confirm) return
>        try {
>            loading.value = true
>            await ConfiguracionService.saveMercadoPagoSettings({
>                mercado_access_token: MERCADO_PAGO.value.mercado_access_token,
>                mercado_notification_token: MERCADO_PAGO.value.mercado_notification_token,
>            })
>            loadConfigurationData()
>            showSuccessDialog('Credenciales de Mercado Pago guardadas correctamente')
>        } catch (error) {
>            showErrorDialogTemprary(error)
>        } finally {
>            loading.value = false
>        }
>    }
>    ```
>
> 5. En el `<template>`, agrega un nuevo `<v-window-item value="mercadopago">` siguiendo exactamente el estilo de la `v-window-item` de `api-microsip` (mismas clases CSS `sichat-primary-action`, `config-actions`, etc.). Sugerencia de markup:
>
>    ```html
>    <v-window-item value="mercadopago">
>        <v-form ref="form_mp" lazy-validation>
>            <v-alert type="info" variant="tonal" density="compact" class="mb-4">
>                Configura el webhook de Mercado Pago apuntando a la URL de abajo.
>                Ambos tokens los encuentras en el panel de Desarrolladores → Credenciales / Webhooks.
>            </v-alert>
>            <v-text-field
>                label="URL del webhook (configura esta URL en Mercado Pago)"
>                prepend-inner-icon="mdi-webhook"
>                :model-value="MERCADO_PAGO.webhook_url"
>                readonly
>                variant="outlined"
>                density="comfortable"
>                rounded="lg"
>                class="mb-3"
>                hint="Copia esta URL al panel de Mercado Pago"
>                persistent-hint
>            />
>            <v-text-field
>                label="Access Token"
>                prepend-inner-icon="mdi-key-outline"
>                v-model="MERCADO_PAGO.mercado_access_token"
>                :rules="required"
>                variant="outlined"
>                density="comfortable"
>                rounded="lg"
>                class="mb-3"
>                hint="APP_USR-... (produccion) o TEST-... (sandbox)"
>                persistent-hint
>            />
>            <v-text-field
>                label="Notification Token (firma del webhook)"
>                prepend-inner-icon="mdi-shield-key-outline"
>                v-model="MERCADO_PAGO.mercado_notification_token"
>                :rules="required"
>                variant="outlined"
>                density="comfortable"
>                rounded="lg"
>            />
>            <div class="config-actions">
>                <v-btn class="sichat-primary-action" rounded="lg" block size="large" elevation="0" @click="saveMercadoPagoSettings" :loading="loading">
>                    <v-icon start>mdi-content-save-outline</v-icon>
>                    Guardar configuración de Mercado Pago
>                </v-btn>
>            </div>
>        </v-form>
>    </v-window-item>
>    ```
>
> Mete este `<v-window-item>` dentro del mismo `<v-window v-model="tab">` donde están los otros, justo antes del de `licencia`.

---

## Prompt 16 — Frontend: crear el form de propiedades del nodo

> En Sichat, crea el archivo `Frontend/src/components/FlowBuilder/properties/forms/SendPaymentLinkForm.vue`. Es el formulario que se muestra en el `NodePropertiesPanel` cuando el usuario selecciona un nodo de tipo `send_payment_link`. Sigue exactamente el patrón de `ConditionForm.vue` (props.payload, emit update:payload, función `update(field, value)`).
>
> Contenido:
>
> ```vue
> <template>
>     <div>
>         <v-text-field
>             :model-value="payload.description || 'Pedido Sichat'"
>             label="Descripción del cobro"
>             prepend-inner-icon="mdi-text-short"
>             placeholder="Pedido Sichat"
>             density="compact"
>             variant="outlined"
>             @update:model-value="update('description', $event)"
>         />
>         <v-text-field
>             :model-value="payload.pause_minutes || 30"
>             label="Minutos a esperar pago"
>             type="number"
>             min="1"
>             max="1440"
>             prepend-inner-icon="mdi-timer-outline"
>             density="compact"
>             variant="outlined"
>             class="mt-2"
>             hint="Después de este tiempo sin webhook, el flujo seguirá por la rama de rechazado."
>             persistent-hint
>             @update:model-value="update('pause_minutes', Number($event) || 30)"
>         />
>         <v-divider class="my-3" />
>         <v-text-field
>             :model-value="payload.approved_label || 'approved'"
>             label="Etiqueta rama PAGO APROBADO"
>             prepend-inner-icon="mdi-check-circle"
>             density="compact"
>             variant="outlined"
>             readonly
>             hint="Esta etiqueta corresponde al handle interno 'approved'."
>             persistent-hint
>         />
>         <v-text-field
>             :model-value="payload.rejected_label || 'rejected'"
>             label="Etiqueta rama PAGO RECHAZADO"
>             prepend-inner-icon="mdi-close-circle"
>             density="compact"
>             variant="outlined"
>             readonly
>             class="mt-2"
>             hint="Esta etiqueta corresponde al handle interno 'rejected'."
>             persistent-hint
>         />
>         <v-alert type="info" variant="tonal" density="compact" class="mt-3">
>             Este nodo cobra el total del carrito ({{ '{{cart.total}}' }}) vía Mercado Pago.
>             Tiene 2 salidas: <code>approved</code> y <code>rejected</code>.
>             Conecta cada una a lo que debe pasar en cada caso.
>         </v-alert>
>     </div>
> </template>
>
> <script setup>
> const props = defineProps({ payload: { type: Object, default: () => ({}) } })
> const emit = defineEmits(['update:payload'])
>
> function update(field, value) {
>     emit('update:payload', { ...props.payload, [field]: value })
> }
> </script>
> ```
>
> Las etiquetas de las ramas son **readonly** porque los handles internos son fijos (`'approved'` / `'rejected'`), igual que `condition` usa fijos (`'yes'`/`'no'`). Si en el futuro quieres permitir labels personalizadas en el UI manteniendo handles fijos internamente, se cambia luego.

---

## Prompt 17 — Frontend: registrar el form en `NodePropertiesPanel`

> En Sichat, edita `Frontend/src/components/FlowBuilder/properties/NodePropertiesPanel.vue`.
>
> 1. Agrega el import (junto a los otros imports de `./forms/...`):
>
>    ```js
>    import SendPaymentLinkForm from './forms/SendPaymentLinkForm.vue'
>    ```
>
> 2. Dentro del objeto `FORM_MAP`, agrega una entrada (puede ir justo después de `cancel_process: TextMessageForm,`):
>
>    ```js
>    send_payment_link: SendPaymentLinkForm,
>    ```

---

## Prompt 18 — Frontend: renderizar los dos handles del nodo en el canvas

> En Sichat, edita `Frontend/src/components/FlowBuilder/canvas/nodes/BaseFlowNode.vue`. Ese componente pinta cada nodo en el canvas y maneja los "handles" (puntos de conexión salientes). Hoy, los nodos con varias salidas son: `condition` (yes/no), `interactive_buttons` (uno por botón) e `interactive_list` (uno por row).
>
> Hay que agregar `send_payment_link` con dos salidas: `approved` (verde) y `rejected` (rojo).
>
> Cambio: dentro del computed `dynamicOutputs`, agrega antes del bloque de `interactive_buttons`:
>
> ```js
> if (meta.value.type === 'send_payment_link') {
>     return [
>         { id: 'approved', label: 'Aprobado', color: '#16a34a' },
>         { id: 'rejected', label: 'Rechazado', color: '#dc2626' },
>     ]
> }
> ```
>
> No toques nada más: el resto del componente ya itera sobre `dynamicOutputs` y pinta los `<Handle>` y los labels automáticamente.

---

## Prompt 19 — Smoke test end-to-end

> Verifica que la integración quedó bien:
>
> 1. Backend: corre `php artisan route:list | grep mercadopago` y confirma que aparece `POST /webhook/mercadopago` con el middleware `mp.webhook`.
> 2. Backend: corre `php artisan tinker` y ejecuta `App\Models\Flow\FlowNode::getAllTypes()`. Debe contener `'send_payment_link'`.
> 3. Backend: corre `php artisan tinker` y ejecuta `app(App\Services\Pagos\MercadoPagoService::class)`. No debe lanzar excepción (aunque el access token esté vacío, el constructor solo lo setea — el error real saldría en `createPreferenceWithId`).
> 4. Frontend: abre Configuración. Debe haber una nueva tab "Mercado Pago". Mete un access token de prueba (`TEST-...`) y un notification token cualquiera, guarda. Recarga la página y verifica que los valores persisten (vienen de la BD, no del `.env`).
> 5. Frontend: abre el Flow Builder, crea un flujo nuevo. En la paleta de nodos, debe aparecer una nueva categoría "Pagos" con el nodo "Link de pago". Arrástralo al canvas y haz click. En el panel de propiedades deben aparecer los campos de descripción y minutos de espera. El nodo en el canvas debe mostrar dos handles abajo con labels "Aprobado" y "Rechazado".
> 6. Conecta un flujo mínimo: `start → (algo que llene `cart.total`) → send_payment_link → approved: message "Gracias" → end. rejected: message "Reintentemos" → end`. Guarda. No debe dar error de validación.
> 7. Para probar el webhook en sandbox: usa `ngrok` o equivalente, apunta el webhook de MP a `https://<ngrok>/webhook/mercadopago` y haz una compra de prueba. Revisa `storage/logs/laravel.log` por las entradas `payment.webhook_received` y `payment.webhook.execution_not_resumable` o `payment.webhook.resume_failed` si hay algo mal.

---

## Notas finales

- **Modelo de datos**: en yamii el ciclo de pago giraba alrededor de `DraftOrder` / `Pedido`. En sichat el carrito está en `FlowExecution::$cart` y los pedidos son `MicrosipDocumento`. Por eso `PaymentAttempt` referencia `flow_execution_id` y `contact_id` directamente, no un pedido. Si más adelante quieres atar el pago a un `MicrosipDocumento` específico (por ejemplo cobrar **después** de crear el pedido), agrégale a `payment_attempts` una columna `microsip_documento_id` y úsala desde el handler.
- **Orden de los nodos en el flujo**: el patrón natural para Microsip es `... → microsip_crear_pedido → (rama 'creado') → send_payment_link → (rama 'approved') → end`. Si quieres cobrar **antes** de crear el pedido, ponlo al revés. El handler funciona en cualquier orden mientras `cart.total > 0`.
- **Multi-tenant**: yamii usa `Company::getConfig('mercado_access_token', ...)` para soportar múltiples empresas. Sichat por ahora es single-tenant — la credencial vive en `configs` (una sola fila). Si en el futuro se vuelve multi-tenant, hay que pasar el `companyId` al `MercadoPagoService` y resolver el token por compañía.
- **Idempotencia del webhook**: MP puede reenviar el mismo evento. El coordinator es seguro porque hace `update` (no `insert`) sobre el `PaymentAttempt` por `external_reference`, y el `resumeFlowIfWaiting` solo actúa si la ejecución sigue en `paused`/`awaiting_input`/`active` — si ya pasó a `completed`, no la mueve.
- **HMAC en sandbox**: cuando estés probando con curl manual, recuerda que el middleware `mp.webhook` rechazará el request si no traes los headers `x-signature` + `x-request-id` válidos. Para probar el flujo puro sin la firma, comenta el `->middleware('mp.webhook')` en la ruta o ten un `x-signature` válido a mano.
