# Prompts — Carrito manual con botones (Cancelar / Aceptar / Pagar) en el módulo de chat admin de Sichat

## Resumen del flujo a construir

El vendedor, desde el panel de Artículos del chat admin (modo admin), arma un carrito (artículos + cantidades), elige si **lleva link de pago o no**, y lo envía al cliente por WhatsApp como un mensaje con botones:

- **Sin pago** → botones `[Aceptar] [Cancelar]`
- **Con pago** → botones `[Pagar] [Cancelar]`

Cuando el cliente responde (el webhook de WhatsApp recibe el `button_reply.id`):

| Botón | Acción |
|---|---|
| **Cancelar** | Se marca el carrito como cancelado, se confirma al cliente. Fin. |
| **Aceptar** (sin pago) | Se crea el pedido en Microsip de inmediato vía `MicrosipDocumentoService::aplicarPedido()` (queda en `microsip_documentos` con reintentos). Confirmación al cliente. |
| **Pagar** (con pago) | Se genera el link de Mercado Pago y se envía. El pedido Microsip se crea **cuando llega la confirmación del webhook de pago** (reusa `PaymentWebhookCoordinator`). |

> **NOTA DE DISEÑO (decisión B)**: en el caso con pago, el pedido Microsip se materializa al CONFIRMAR el pago, no antes — así no quedan pedidos basura de gente que no pagó. Si prefieres crear el pedido Microsip de inmediato al apretar "Pagar" y solo marcarlo como pagado después (decisión A), está señalado en el Prompt 7 cómo cambiarlo.

## Piezas que YA existen en Sichat (no reinventar)

- `App\Services\Whatsapp\WhatsAppSender::sendInteractiveButtons(phone, body, buttons, header?, footer?)` — manda botones interactivos (máx 3). Se instancia con `app(WhatsAppSender::class)`.
- `App\Services\Microsip\MicrosipDocumentoService::aplicarPedido(array $body, string $serie, array $meta)` — crea pedido en Microsip, lo guarda en `microsip_documentos` con estatus/reintentos. El `$body` se arma como en `CrearPedidoHandler::buildBody()` (tipoDocto 'P', resolverPrecios false, renglones con articuloId/unidades/precioUnitario).
- `App\Models\BotContactMicrosipCliente` (relación `Contact::hasOne`) — campo `cliente_id` que liga un contacto con su cliente Microsip.
- El webhook de WhatsApp (`WhatsappWebhookController`) ya lee `button_reply.id` y `button_reply.title` cuando `type == 'interactive'`.
- La integración de Mercado Pago de los prompts anteriores: `MercadoPagoService`, modelo `PaymentAttempt`, `PaymentWebhookController`, `PaymentWebhookCoordinator`. **Estos prompts asumen que esa integración ya está aplicada.** Si no, aplica primero `prompts-mercadopago-sichat.md`.
- Frontend: `Articulos.vue` (panel derecho), `ArticulosStore.js`, `ChatStore.js` (`viewCarrito`, `contactoSeleccionado`).

---

## Prompt 1 — Migración de la tabla `cart_orders`

> En Sichat (Backend Laravel), crea una migración para una tabla `cart_orders`. Esta tabla recuerda cada carrito que un vendedor envió a un cliente desde el módulo de chat admin: a qué contacto, qué artículos/cantidades, si lleva pago, y en qué estado está. Cuando el cliente apriete un botón (Aceptar/Pagar/Cancelar), el webhook buscará el carrito por su id para saber qué hacer.
>
> Las tablas `contacts` y `users` ya existen. Crea `Backend/database/migrations/{timestamp}_create_cart_orders_table.php`:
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
>         Schema::create('cart_orders', function (Blueprint $table) {
>             $table->id();
>             $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
>             $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
>             $table->boolean('con_pago')->default(false); // true => boton Pagar; false => boton Aceptar
>             $table->json('items'); // [{articulo_id, clave, nombre, cantidad, precio}]
>             $table->decimal('total', 12, 2)->default(0);
>             $table->string('currency', 8)->default('MXN');
>             // pending: enviado, esperando que el cliente apriete un boton
>             // accepted: el cliente acepto (sin pago) -> pedido creado
>             // paying: el cliente eligio pagar -> link enviado, esperando webhook MP
>             // paid: pago confirmado -> pedido creado
>             // cancelled: el cliente cancelo
>             // expired: nunca respondio (opcional, via job futuro)
>             $table->string('status', 20)->default('pending');
>             $table->unsignedBigInteger('microsip_documento_id')->nullable(); // pedido creado en microsip_documentos
>             $table->unsignedBigInteger('payment_attempt_id')->nullable();     // intento de pago MP (si con_pago)
>             $table->json('meta')->nullable(); // wamid del mensaje de botones, etc.
>             $table->timestamps();
>
>             $table->index(['contact_id', 'status']);
>         });
>     }
>
>     public function down(): void
>     {
>         Schema::dropIfExists('cart_orders');
>     }
> };
> ```
>
> Corre `php artisan migrate`.

---

## Prompt 2 — Modelo `CartOrder`

> En Sichat, crea `Backend/app/Models/CartOrder.php`:
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Models;
>
> use Illuminate\Database\Eloquent\Model;
> use Illuminate\Database\Eloquent\Relations\BelongsTo;
>
> class CartOrder extends Model
> {
>     protected $fillable = [
>         'contact_id',
>         'created_by_user_id',
>         'con_pago',
>         'items',
>         'total',
>         'currency',
>         'status',
>         'microsip_documento_id',
>         'payment_attempt_id',
>         'meta',
>     ];
>
>     protected $casts = [
>         'con_pago' => 'boolean',
>         'items' => 'array',
>         'meta' => 'array',
>         'total' => 'decimal:2',
>     ];
>
>     public const STATUS_PENDING = 'pending';
>     public const STATUS_ACCEPTED = 'accepted';
>     public const STATUS_PAYING = 'paying';
>     public const STATUS_PAID = 'paid';
>     public const STATUS_CANCELLED = 'cancelled';
>     public const STATUS_EXPIRED = 'expired';
>
>     public function contact(): BelongsTo
>     {
>         return $this->belongsTo(Contact::class);
>     }
> }
> ```

---

## Prompt 3 — Servicio que arma el body del pedido Microsip (reutilizable)

> En Sichat existe `App\Services\Flow\Handlers\Microsip\CrearPedidoHandler` que ya sabe convertir el carrito de una ejecución de flow en un pedido Microsip (método privado `buildBody` y `buildRenglones`). Como ahora el carrito viene del panel admin (no de un flow), vamos a extraer esa lógica a un servicio reutilizable para no duplicar reglas (tipoDocto 'P', resolverPrecios false, etc.).
>
> Crea `Backend/app/Services/Pedidos/CartOrderToMicrosip.php`. Toma un `CartOrder`, resuelve el `cliente_id` Microsip del contacto (vía la relación `BotContactMicrosipCliente`), arma el body y lo aplica con `MicrosipDocumentoService::aplicarPedido()`. Devuelve el `MicrosipDocumento` (o null si no se pudo por falta de cliente).
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Pedidos;
>
> use App\Models\CartOrder;
> use App\Models\Contact;
> use App\Models\Microsip\MicrosipDocumento;
> use App\Services\Microsip\MicrosipDocumentoService;
> use Illuminate\Support\Facades\Log;
>
> class CartOrderToMicrosip
> {
>     public function __construct(private MicrosipDocumentoService $documentoService) {}
>
>     /**
>      * Crea el pedido Microsip a partir de un CartOrder. Devuelve el documento
>      * (estatus enviado / error / pendiente) o null si no hay cliente Microsip.
>      */
>     public function crear(CartOrder $cartOrder): ?MicrosipDocumento
>     {
>         $contact = Contact::with('microsipCliente')->find($cartOrder->contact_id);
>         // La relacion en Contact.php se llama microsipCliente():
>         //   public function microsipCliente() { return $this->hasOne(BotContactMicrosipCliente::class); }
>         $clienteId = $contact?->microsipCliente?->cliente_id;
>
>         if ($clienteId === null || (int) $clienteId <= 0) {
>             Log::warning('cart_order.sin_cliente_microsip', ['cart_order_id' => $cartOrder->id]);
>             return null;
>         }
>
>         $renglones = $this->buildRenglones($cartOrder->items ?? []);
>         if ($renglones === []) {
>             Log::warning('cart_order.carrito_vacio', ['cart_order_id' => $cartOrder->id]);
>             return null;
>         }
>
>         $serie = 'PED';
>         $body = $this->buildBody((int) $clienteId, $renglones, $serie);
>
>         return $this->documentoService->aplicarPedido($body, $serie, [
>             'cliente_id' => (int) $clienteId,
>             'contact_id' => $cartOrder->contact_id,
>             'flow_execution_id' => null, // viene del panel admin, no de un flow
>         ]);
>     }
>
>     /**
>      * @param array<int, array<string, mixed>> $items
>      * @return array<int, array<string, mixed>>
>      */
>     private function buildRenglones(array $items): array
>     {
>         $renglones = [];
>         foreach ($items as $item) {
>             $articuloId = $item['articulo_id'] ?? null;
>             $unidades = (float) ($item['cantidad'] ?? 0);
>             if ($articuloId === null || $unidades <= 0) {
>                 continue;
>             }
>             $precio = (float) ($item['precio'] ?? 0);
>             $renglones[] = [
>                 'articuloId' => (int) $articuloId,
>                 'unidades' => $unidades,
>                 'precioUnitario' => $precio > 0 ? $precio : null,
>                 'pctjeDscto' => 0,
>                 'notas' => '',
>             ];
>         }
>         return $renglones;
>     }
>
>     /**
>      * Mismas reglas que CrearPedidoHandler::buildBody (tipoDocto P, resolverPrecios false).
>      * vendedorId/almacenId/sucursalId: usa los defaults de config Microsip.
>      */
>     private function buildBody(int $clienteId, array $renglones, string $serie): array
>     {
>         return array_filter([
>             'fecha' => now()->toDateString(),
>             'serie' => $serie,
>             'tipoDocto' => 'P',
>             'clienteId' => $clienteId,
>             'dirConsigId' => 0,
>             'almacenId' => is_numeric(env('MICROSIP_CAT_ALMACEN_ID')) ? (int) env('MICROSIP_CAT_ALMACEN_ID') : null,
>             'sucursalId' => is_numeric(env('MICROSIP_CAT_SUCURSAL_ID')) ? (int) env('MICROSIP_CAT_SUCURSAL_ID') : 1,
>             'tipoDscto' => 'P',
>             'descuento' => 0,
>             'ordenCompra' => '',
>             'descripcion' => 'Pedido desde Sichat (panel admin)',
>             'vendedorId' => 0,
>             'imptoSustituidoId' => 0,
>             'imptoSustitutoId' => 0,
>             'monedaId' => 1,
>             'resolverPrecios' => false,
>             'renglones' => $renglones,
>         ], static fn ($v) => $v !== null);
>     }
> }
> ```
>
> **Confirmado**: la relación en `Backend/app/Models/Contact.php` se llama `microsipCliente()` (un `hasOne(BotContactMicrosipCliente::class)`), por eso el código usa `$contact->microsipCliente->cliente_id` y `with('microsipCliente')`. No la cambies.

---

## Prompt 4 — Servicio coordinador del carrito (la lógica central)

> En Sichat, crea `Backend/app/Services/Pedidos/CartOrderCoordinator.php`. Centraliza las 2 operaciones del ciclo de vida de un carrito enviado desde el panel admin:
>
> 1. `enviar(CartOrder $cartOrder)`: arma el resumen de texto y manda el mensaje de botones por WhatsApp ([Aceptar]/[Cancelar] o [Pagar]/[Cancelar] según `con_pago`). Los IDs de los botones llevan el id del carrito embebido para poder resolverlo en el webhook.
> 2. `procesarRespuesta(CartOrder $cartOrder, string $accion)`: maneja lo que el cliente apretó (`'accept'`, `'pay'`, `'cancel'`).
>
> Convención de IDs de botón (clave — el webhook los parsea):
> - `cart_accept_{id}` → aceptar (sin pago)
> - `cart_pay_{id}` → pagar
> - `cart_cancel_{id}` → cancelar
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Services\Pedidos;
>
> use App\Models\CartOrder;
> use App\Models\Contact;
> use App\Models\Message;
> use App\Services\Whatsapp\WhatsAppSender;
> use Illuminate\Support\Facades\Log;
>
> class CartOrderCoordinator
> {
>     public function __construct(
>         private CartOrderToMicrosip $cartToMicrosip,
>     ) {}
>
>     /**
>      * Manda el carrito al cliente como mensaje de botones interactivos.
>      */
>     public function enviar(CartOrder $cartOrder): void
>     {
>         $contact = Contact::find($cartOrder->contact_id);
>         if (!$contact) {
>             throw new \RuntimeException('Contacto no encontrado para el carrito ' . $cartOrder->id);
>         }
>
>         $body = $this->resumen($cartOrder);
>
>         if ($cartOrder->con_pago) {
>             $buttons = [
>                 ['id' => "cart_pay_{$cartOrder->id}", 'title' => 'Pagar'],
>                 ['id' => "cart_cancel_{$cartOrder->id}", 'title' => 'Cancelar'],
>             ];
>         } else {
>             $buttons = [
>                 ['id' => "cart_accept_{$cartOrder->id}", 'title' => 'Aceptar'],
>                 ['id' => "cart_cancel_{$cartOrder->id}", 'title' => 'Cancelar'],
>             ];
>         }
>
>         $resp = app(WhatsAppSender::class)->sendInteractiveButtons(
>             $contact->phone,
>             $body,
>             $buttons,
>             'Resumen de tu pedido',
>         );
>
>         // Guardar el mensaje en el chat para que el agente lo vea (espejo del
>         // patron de WhatsappController::sendArticulos).
>         $wamid = $resp['message_id'] ?? ($resp['raw']['messages'][0]['id'] ?? null);
>         Message::create([
>             'fb_message_id' => $wamid,
>             'contact_id' => $contact->id,
>             'value' => $body,
>             'buttons' => json_encode($buttons),
>             'components' => '[]',
>             'is_message_by_contact' => 0,
>             'status' => 1,
>             'header_image' => '',
>             'created_at' => now(),
>             'updated_at' => now(),
>         ]);
>
>         $meta = $cartOrder->meta ?? [];
>         $meta['buttons_wamid'] = $wamid;
>         $cartOrder->update(['meta' => $meta]);
>     }
>
>     /**
>      * Procesa el boton que apreto el cliente. $accion: 'accept' | 'pay' | 'cancel'.
>      */
>     public function procesarRespuesta(CartOrder $cartOrder, string $accion): void
>     {
>         // Idempotencia: si ya no esta pendiente, ignorar (boton apretado 2 veces).
>         if ($cartOrder->status !== CartOrder::STATUS_PENDING) {
>             Log::info('cart_order.respuesta_ignorada_no_pending', [
>                 'cart_order_id' => $cartOrder->id,
>                 'status' => $cartOrder->status,
>                 'accion' => $accion,
>             ]);
>             return;
>         }
>
>         $contact = Contact::find($cartOrder->contact_id);
>
>         if ($accion === 'cancel') {
>             $cartOrder->update(['status' => CartOrder::STATUS_CANCELLED]);
>             $this->responder($contact, 'Tu pedido fue cancelado. Si quieres retomarlo, avisanos.');
>             return;
>         }
>
>         if ($accion === 'accept') {
>             // Sin pago: crear pedido Microsip de inmediato.
>             $doc = $this->cartToMicrosip->crear($cartOrder);
>             if ($doc === null) {
>                 $this->responder($contact, 'No pudimos registrar tu pedido (cliente no identificado). Un asesor te contactara.');
>                 return;
>             }
>             $cartOrder->update([
>                 'status' => CartOrder::STATUS_ACCEPTED,
>                 'microsip_documento_id' => $doc->id,
>             ]);
>             $folio = $doc->folio ? " Folio: {$doc->folio}." : '';
>             $this->responder($contact, "Pedido confirmado.{$folio} Gracias por tu compra.");
>             return;
>         }
>
>         if ($accion === 'pay') {
>             // Con pago: generar link MP. El pedido Microsip se crea cuando el
>             // webhook de pago confirme (ver PaymentWebhookCoordinator, Prompt 7).
>             $this->iniciarPago($cartOrder, $contact);
>             return;
>         }
>     }
>
>     /**
>      * Genera la preferencia MP, manda el link y deja el carrito en 'paying'.
>      */
>     private function iniciarPago(CartOrder $cartOrder, ?Contact $contact): void
>     {
>         try {
>             $mp = app(\App\Services\Pagos\MercadoPagoService::class);
>             $reference = 'mp_' . \Illuminate\Support\Str::uuid();
>             $pref = $mp->createPreferenceWithId([
>                 'title' => 'Pedido Sichat #' . $cartOrder->id,
>                 'quantity' => 1,
>                 'unit_price' => (float) $cartOrder->total,
>                 'currency_id' => $cartOrder->currency ?: 'MXN',
>             ], ['reference_id' => $reference]);
>
>             $attempt = \App\Models\PaymentAttempt::create([
>                 'provider' => 'mercadopago',
>                 'external_reference' => $reference,
>                 'preference_id' => $pref['preference_id'],
>                 'init_point' => $pref['init_point'],
>                 'amount' => $cartOrder->total,
>                 'currency' => $cartOrder->currency ?: 'MXN',
>                 'status' => \App\Models\PaymentAttempt::STATUS_PENDING,
>                 'contact_id' => $cartOrder->contact_id,
>                 'flow_execution_id' => null,
>                 'flow_node_id' => null,
>                 'payload' => ['cart_order_id' => $cartOrder->id],
>             ]);
>
>             $cartOrder->update([
>                 'status' => CartOrder::STATUS_PAYING,
>                 'payment_attempt_id' => $attempt->id,
>             ]);
>
>             $this->responder($contact, "Puedes realizar tu pago aqui:\n{$pref['init_point']}");
>         } catch (\Throwable $e) {
>             Log::error('cart_order.pago_error', [
>                 'cart_order_id' => $cartOrder->id,
>                 'error' => $e->getMessage(),
>             ]);
>             $this->responder($contact, 'Hubo un problema al generar el link de pago. Un asesor te contactara.');
>         }
>     }
>
>     private function responder(?Contact $contact, string $text): void
>     {
>         if (!$contact) return;
>         try {
>             $resp = app(WhatsAppSender::class)->sendText($contact->phone, $text);
>             $wamid = $resp['message_id'] ?? null;
>             Message::create([
>                 'fb_message_id' => $wamid,
>                 'contact_id' => $contact->id,
>                 'value' => $text,
>                 'buttons' => '[]',
>                 'components' => '[]',
>                 'is_message_by_contact' => 0,
>                 'status' => 1,
>                 'header_image' => '',
>                 'created_at' => now(),
>                 'updated_at' => now(),
>             ]);
>         } catch (\Throwable $e) {
>             Log::error('cart_order.responder_error', ['error' => $e->getMessage()]);
>         }
>     }
>
>     private function resumen(CartOrder $cartOrder): string
>     {
>         $lineas = ['Resumen de tu pedido:'];
>         foreach ($cartOrder->items ?? [] as $item) {
>             $cant = (int) ($item['cantidad'] ?? 1);
>             $nombre = $item['nombre'] ?? 'Articulo';
>             $precio = number_format((float) ($item['precio'] ?? 0), 2);
>             $lineas[] = "• {$cant} x {$nombre} — \${$precio}";
>         }
>         $total = number_format((float) $cartOrder->total, 2);
>         $lineas[] = "";
>         $lineas[] = "Total: \${$total}";
>         return implode("\n", $lineas);
>     }
> }
> ```
>
> **Importante antes de pegar**:
>
> - **Confirmado**: `WhatsAppSender::sendText(string $toPhone, string $text): array` existe y devuelve `['message_id' => ..., 'raw' => ...]`. Úsalo tal cual en `responder()`.
> - Verifica que el modelo `Message` tenga esos campos en `$fillable` (o `$guarded = []`). El patrón se copió de `WhatsappController::sendArticulos`, así que debería calzar; si algún campo no existe, quítalo.
> - `MercadoPagoService`, `PaymentAttempt` provienen de los prompts de Mercado Pago. Si aún no los aplicaste, hazlo primero.

---

## Prompt 5 — Controller + ruta para enviar el carrito desde el panel

> En Sichat, crea `Backend/app/Http/Controllers/CartOrderController.php`. Recibe del frontend el carrito armado por el vendedor (artículos con cantidades, total, flag con_pago, teléfono del cliente), crea un `CartOrder` y lo manda con `CartOrderCoordinator::enviar()`.
>
> ```php
> <?php
> declare(strict_types=1);
>
> namespace App\Http\Controllers;
>
> use App\Http\Helpers\ApiResponse;
> use App\Models\CartOrder;
> use App\Models\Contact;
> use App\Services\Pedidos\CartOrderCoordinator;
> use Illuminate\Http\Request;
>
> class CartOrderController extends Controller
> {
>     public function __construct(private CartOrderCoordinator $coordinator) {}
>
>     public function enviar(Request $request)
>     {
>         $validated = $request->validate([
>             'phone' => 'required|string',
>             'con_pago' => 'required|boolean',
>             'items' => 'required|array|min:1',
>             'items.*.articulo_id' => 'required',
>             'items.*.nombre' => 'required|string',
>             'items.*.cantidad' => 'required|numeric|min:0.01',
>             'items.*.precio' => 'required|numeric|min:0',
>             'items.*.clave' => 'nullable|string',
>         ]);
>
>         $contact = Contact::where('phone', $validated['phone'])->first();
>         if (!$contact) {
>             return ApiResponse::response('error', 'Contacto no encontrado', [], 404);
>         }
>
>         $total = 0;
>         foreach ($validated['items'] as $it) {
>             $total += (float) $it['precio'] * (float) $it['cantidad'];
>         }
>
>         $cartOrder = CartOrder::create([
>             'contact_id' => $contact->id,
>             'created_by_user_id' => optional($request->user())->id,
>             'con_pago' => $validated['con_pago'],
>             'items' => $validated['items'],
>             'total' => $total,
>             'currency' => 'MXN',
>             'status' => CartOrder::STATUS_PENDING,
>         ]);
>
>         try {
>             $this->coordinator->enviar($cartOrder);
>         } catch (\Throwable $e) {
>             return ApiResponse::response('error', 'No se pudo enviar el carrito: ' . $e->getMessage(), [], 500);
>         }
>
>         return ApiResponse::response('success', 'Carrito enviado al cliente', [
>             'cart_order_id' => $cartOrder->id,
>         ], 200);
>     }
> }
> ```
>
> Registra la ruta en `Backend/routes/Admin/RoutesWhatsapp.php` (junto a `/send-articulos` que ya existe ahí):
>
> ```php
> use App\Http\Controllers\CartOrderController;
>
> Route::post('/cart-orders/enviar', [CartOrderController::class, 'enviar']);
> ```
>
> Verifica el formato de `ApiResponse::response(...)` mirando cómo lo usan otros métodos (p. ej. `WhatsappController::sendArticulos`) y ajusta el orden de parámetros si difiere.

---

## Prompt 6 — Enganchar la respuesta del cliente en el webhook de WhatsApp

> En Sichat, el webhook entrante `Backend/app/Http/Controllers/WhatsappWebhookController.php` procesa los mensajes de WhatsApp. Cuando llega un `interactive` de tipo `button_reply`, trae el `id` del botón apretado. Nuestros carritos usan ids con prefijo `cart_accept_`, `cart_pay_`, `cart_cancel_`.
>
> Hay que interceptar esos botones ANTES de que el mensaje se entregue al FlowMaker o al bot legacy, procesarlos con el `CartOrderCoordinator` y cortar.
>
> En el método `handle()`, justo DESPUÉS de resolver `$contact` y `$botPhone`, y ANTES de la línea `if ($this->dispatchToFlowMaker(...))` (cerca de la línea 143), agrega un bloque que detecte el button_reply de carrito:
>
> ```php
> // --- Carrito admin: interceptar respuesta a botones de carrito ---
> if (($value['messages'][0]['type'] ?? null) === 'interactive') {
>     $btnId = $value['messages'][0]['interactive']['button_reply']['id'] ?? null;
>     if ($btnId && $this->handleCartButton($contact, $btnId)) {
>         // Persistir el mensaje entrante para que el agente lo vea en el chat.
>         $this->persistInboundForAgentChat($contact, $value['messages'][0], $type, $messageID, $context, $botPhone);
>         return response('EVENT_RECEIVED', 200);
>     }
> }
> ```
>
> Y agrega este método privado nuevo en la misma clase (cerca de `dispatchToFlowMaker`):
>
> ```php
> /**
>  * Si el button_reply.id corresponde a un carrito (cart_accept_/cart_pay_/
>  * cart_cancel_), lo procesa y devuelve true (mensaje consumido). Si no es un
>  * boton de carrito, devuelve false para que siga el flujo normal.
>  */
> private function handleCartButton(\App\Models\Contact $contact, string $btnId): bool
> {
>     $map = [
>         'cart_accept_' => 'accept',
>         'cart_pay_' => 'pay',
>         'cart_cancel_' => 'cancel',
>     ];
>
>     foreach ($map as $prefix => $accion) {
>         if (str_starts_with($btnId, $prefix)) {
>             $id = (int) substr($btnId, strlen($prefix));
>             $cartOrder = \App\Models\CartOrder::find($id);
>             if (!$cartOrder || $cartOrder->contact_id !== $contact->id) {
>                 \Log::warning('cart_order.boton_sin_match', ['btn_id' => $btnId, 'contact_id' => $contact->id]);
>                 return false;
>             }
>             try {
>                 app(\App\Services\Pedidos\CartOrderCoordinator::class)->procesarRespuesta($cartOrder, $accion);
>             } catch (\Throwable $e) {
>                 \Log::error('cart_order.procesar_error', ['error' => $e->getMessage(), 'cart_order_id' => $id]);
>             }
>             return true;
>         }
>     }
>
>     return false;
> }
> ```
>
> **Importante**: confirma que el método `persistInboundForAgentChat` exista con esa firma exacta en el controller (en el código vista está cerca de la línea 393). Si la firma difiere, ajusta la llamada. Si prefieres no persistir el mensaje del cliente, puedes quitar esa línea y solo hacer `return response('EVENT_RECEIVED', 200);`.

---

## Prompt 7 — Conectar la confirmación de pago con la creación del pedido Microsip

> En Sichat ya existe `App\Services\Pagos\PaymentWebhookCoordinator` (de los prompts de Mercado Pago), cuyo método `process()` actualiza el `PaymentAttempt` y, si está atado a un flow, lo reanuda. Ahora hay que extenderlo para el caso del carrito admin: si el `PaymentAttempt` está ligado a un `CartOrder` (vía `payload['cart_order_id']`) y el pago fue aprobado, hay que crear el pedido Microsip y marcar el carrito como pagado.
>
> Abre `Backend/app/Services/Pagos/PaymentWebhookCoordinator.php`. En el método `process()`, justo después de `$attempt->update([...])` y antes (o después) de `$this->resumeFlowIfWaiting(...)`, agrega una llamada a un nuevo método `resolveCartOrderIfAny`:
>
> ```php
> $this->resolveCartOrderIfAny($attempt, $newStatus);
> ```
>
> Y agrega el método privado:
>
> ```php
> /**
>  * Si el intento viene de un carrito del panel admin (payload.cart_order_id) y
>  * el pago fue aprobado, crea el pedido Microsip y marca el carrito como pagado.
>  * Si fue rechazado/cancelado, marca el carrito como cancelado.
>  */
> private function resolveCartOrderIfAny(\App\Models\PaymentAttempt $attempt, string $status): void
> {
>     $cartOrderId = $attempt->payload['cart_order_id'] ?? null;
>     if (!$cartOrderId) {
>         return;
>     }
>
>     $cartOrder = \App\Models\CartOrder::find($cartOrderId);
>     if (!$cartOrder || $cartOrder->status !== \App\Models\CartOrder::STATUS_PAYING) {
>         return; // idempotencia: ya resuelto
>     }
>
>     $contact = \App\Models\Contact::find($cartOrder->contact_id);
>
>     if ($status === \App\Models\PaymentAttempt::STATUS_APPROVED) {
>         $doc = app(\App\Services\Pedidos\CartOrderToMicrosip::class)->crear($cartOrder);
>         $cartOrder->update([
>             'status' => \App\Models\CartOrder::STATUS_PAID,
>             'microsip_documento_id' => $doc?->id,
>         ]);
>         if ($contact) {
>             $folio = $doc?->folio ? " Folio: {$doc->folio}." : '';
>             $this->notificar($contact, "Recibimos tu pago. Pedido confirmado.{$folio} Gracias.");
>         }
>     } elseif (in_array($status, [
>         \App\Models\PaymentAttempt::STATUS_REJECTED,
>         \App\Models\PaymentAttempt::STATUS_CANCELLED,
>         \App\Models\PaymentAttempt::STATUS_CHARGED_BACK,
>     ], true)) {
>         $cartOrder->update(['status' => \App\Models\CartOrder::STATUS_CANCELLED]);
>         if ($contact) {
>             $this->notificar($contact, 'Tu pago no se completó. El pedido fue cancelado, puedes intentarlo de nuevo.');
>         }
>     }
> }
>
> private function notificar(\App\Models\Contact $contact, string $text): void
> {
>     try {
>         app(\App\Services\Whatsapp\WhatsAppSender::class)->sendText($contact->phone, $text);
>     } catch (\Throwable $e) {
>         \Log::error('cart_order.notificar_pago_error', ['error' => $e->getMessage()]);
>     }
> }
> ```
>
> Agrega los `use` necesarios al inicio del archivo si no están: `use App\Services\Whatsapp\WhatsAppSender;` (los demás se referencian con FQN inline arriba, así que no son obligatorios).
>
> **VARIANTE — decisión A (crear el pedido Microsip al apretar Pagar, no al confirmar)**: si prefieres este comportamiento, NO uses este prompt tal cual. En su lugar: en `CartOrderCoordinator::iniciarPago()` (Prompt 4) llama a `$this->cartToMicrosip->crear($cartOrder)` ANTES de generar el link y guarda el `microsip_documento_id`; y aquí en `resolveCartOrderIfAny`, en el caso aprobado, en vez de crear el pedido solo actualiza el estatus del carrito a `paid` (el documento ya existe). Esto deja registro del pedido aunque el cliente no pague.

---

## Prompt 8 — Frontend: servicio del carrito

> En Sichat (Frontend Vue), edita o crea el servicio del carrito. Ya existe `Frontend/src/services/Carrito/ArticulosService.js`. Agrega ahí un método nuevo (o crea `CartOrderService.js` en la misma carpeta):
>
> ```js
> enviarCarrito(data) {
>     return axios.post('/cart-orders/enviar', data)
> },
> ```
>
> Si lo agregas a `ArticulosService.js`, queda junto a `enviarArticulos`.

---

## Prompt 9 — Frontend: store del carrito temporal

> En Sichat, el archivo `Frontend/src/stores/CarritoTemporalStore.js` existe pero está prácticamente vacío (solo `articulos = ref([])` y ni siquiera exporta un nombre único — define `useCarritoStore`, igual que `CarritoStore.js`, lo cual es un bug de copia). Reescríbelo para que sea el carrito que el vendedor arma en el panel admin.
>
> Reemplaza TODO el contenido de `Frontend/src/stores/CarritoTemporalStore.js` con:
>
> ```js
> import { computed, ref } from 'vue'
> import { defineStore } from 'pinia'
> import { showErrorDialogTemprary, showSuccessDialog, showConfirmDialog } from '@/Utils/Dialogs'
> import ArticulosService from '@/services/Carrito/ArticulosService'
> import { useChatStore } from './ChatStore'
>
> export const useCarritoTemporalStore = defineStore('CarritoTemporalStore', () => {
>     const chatStore = useChatStore()
>
>     // items: [{ articulo_id, clave, nombre, precio, cantidad, mostrar_imagen }]
>     const items = ref([])
>     const conPago = ref(false)
>     const loading = ref(false)
>
>     const total = computed(() =>
>         items.value.reduce((acc, it) => acc + Number(it.precio) * Number(it.cantidad), 0)
>     )
>     const count = computed(() =>
>         items.value.reduce((acc, it) => acc + Number(it.cantidad), 0)
>     )
>
>     // Agrega un articulo del panel (formato Microsip: NOMBRE, CLAVE_ARTICULO,
>     // PRECIO_IMPUESTO, ARTICULO_ID/articulo_id). Si ya existe, suma cantidad.
>     function agregar(articulo) {
>         const articuloId = articulo.ARTICULO_ID ?? articulo.articulo_id ?? articulo.id
>         const existente = items.value.find(it => it.articulo_id === articuloId)
>         if (existente) {
>             existente.cantidad += 1
>             return
>         }
>         items.value.push({
>             articulo_id: articuloId,
>             clave: articulo.CLAVE_ARTICULO ?? '',
>             nombre: articulo.NOMBRE ?? 'Articulo',
>             precio: Number(articulo.PRECIO_IMPUESTO ?? 0),
>             cantidad: 1,
>             mostrar_imagen: articulo.mostrar_imagen ?? true,
>         })
>     }
>
>     function quitar(articuloId) {
>         items.value = items.value.filter(it => it.articulo_id !== articuloId)
>     }
>
>     function setCantidad(articuloId, cantidad) {
>         const it = items.value.find(i => i.articulo_id === articuloId)
>         if (it) it.cantidad = Math.max(1, Number(cantidad) || 1)
>     }
>
>     function vaciar() {
>         items.value = []
>         conPago.value = false
>     }
>
>     async function enviarCarrito() {
>         if (!items.value.length) {
>             showErrorDialogTemprary('El carrito está vacío.')
>             return
>         }
>         if (!chatStore.contactoSeleccionado) {
>             showErrorDialogTemprary('No hay un cliente seleccionado.')
>             return
>         }
>
>         const tipo = conPago.value ? 'con link de pago' : 'sin pago (solo aceptar/cancelar)'
>         const ok = await showConfirmDialog(`¿Enviar este carrito al cliente ${tipo}?`)
>         if (!ok) return
>
>         try {
>             loading.value = true
>             await ArticulosService.enviarCarrito({
>                 phone: chatStore.contactoSeleccionado.phone,
>                 con_pago: conPago.value,
>                 items: items.value.map(it => ({
>                     articulo_id: it.articulo_id,
>                     clave: it.clave,
>                     nombre: it.nombre,
>                     precio: it.precio,
>                     cantidad: it.cantidad,
>                 })),
>             })
>             showSuccessDialog('Carrito enviado al cliente correctamente.')
>             vaciar()
>         } catch (error) {
>             showErrorDialogTemprary(error)
>         } finally {
>             loading.value = false
>         }
>     }
>
>     return {
>         items, conPago, loading, total, count,
>         agregar, quitar, setCantidad, vaciar, enviarCarrito,
>     }
> })
> ```
>
> Nota: el `ArticulosService.enviarCarrito` se agregó en el Prompt 8. Verifica que `@/Utils/Dialogs` exporte `showConfirmDialog`, `showSuccessDialog` y `showErrorDialogTemprary` (ya se usan en otros stores como `ArticulosStore`).

---

## Prompt 10 — Frontend: botón "Carrito" funcional + mini panel del carrito

> En Sichat, edita `Frontend/src/views/Admin/Chat/Components/Articulos.vue`. Hoy tiene en el footer dos botones: "Enviar" (manda los seleccionados como mensajes sueltos — déjalo igual) y "Carrito" (que NO hace nada). Hay que:
>
> 1. Hacer que el botón "Carrito" agregue los artículos seleccionados al carrito temporal.
> 2. Mostrar un mini panel del carrito armado (items con cantidad editable, total), un switch "con link de pago" y un botón "Enviar carrito al cliente".
>
> En el `<script setup>`, importa y usa el store:
>
> ```js
> import { useCarritoTemporalStore } from '@/stores/CarritoTemporalStore'
> const carritoTemporal = useCarritoTemporalStore()
>
> function agregarSeleccionadosAlCarrito() {
>     articulosStore.articulosSeleccionados.forEach(a => carritoTemporal.agregar(a))
>     // Deseleccionar tras agregar (opcional)
>     articulosStore.articulos.forEach(a => { a.selected = false })
> }
> ```
>
> En el `<template>`, cambia el botón "Carrito" del footer para que llame a la función:
>
> ```html
> <v-btn variant="tonal" color="sibot" rounded="lg" @click="agregarSeleccionadosAlCarrito">
>     <v-icon start>mdi-cart-plus</v-icon>
>     Carrito
> </v-btn>
> ```
>
> Y agrega, debajo del `<div class="chat-articulos-grid">` (o donde quepa visualmente, antes del footer), un bloque para el carrito armado. Algo así:
>
> ```html
> <section v-if="carritoTemporal.items.length" class="chat-carrito-panel">
>     <header class="chat-carrito-header">
>         <span><v-icon size="16" class="me-1">mdi-cart</v-icon> Carrito ({{ carritoTemporal.count }})</span>
>         <v-btn size="x-small" variant="text" color="error" @click="carritoTemporal.vaciar">Vaciar</v-btn>
>     </header>
>
>     <div v-for="it in carritoTemporal.items" :key="it.articulo_id" class="chat-carrito-item">
>         <div class="chat-carrito-item-name">{{ it.nombre }}</div>
>         <div class="chat-carrito-item-controls">
>             <v-text-field
>                 :model-value="it.cantidad"
>                 type="number"
>                 min="1"
>                 density="compact"
>                 variant="outlined"
>                 hide-details
>                 style="max-width: 80px"
>                 @update:model-value="carritoTemporal.setCantidad(it.articulo_id, $event)"
>             />
>             <span class="chat-carrito-item-precio">${{ (it.precio * it.cantidad).toFixed(2) }}</span>
>             <v-btn icon="mdi-close" size="x-small" variant="text" @click="carritoTemporal.quitar(it.articulo_id)" />
>         </div>
>     </div>
>
>     <div class="chat-carrito-total">Total: ${{ carritoTemporal.total.toFixed(2) }}</div>
>
>     <v-switch
>         v-model="carritoTemporal.conPago"
>         label="Enviar con link de pago"
>         color="sibot"
>         density="compact"
>         hide-details
>         inset
>     />
>
>     <v-btn
>         class="sichat-primary-action"
>         block
>         rounded="lg"
>         elevation="0"
>         :loading="carritoTemporal.loading"
>         @click="carritoTemporal.enviarCarrito"
>     >
>         <v-icon start>mdi-send-outline</v-icon>
>         Enviar carrito al cliente
>     </v-btn>
> </section>
> ```
>
> Agrega estilos mínimos en el `<style scoped>` para `.chat-carrito-panel`, `.chat-carrito-header`, `.chat-carrito-item`, `.chat-carrito-item-controls`, `.chat-carrito-total` (usa las variables CSS existentes como `--space-4`, etc., siguiendo el resto del archivo). Mantén la estética del panel.

---

## Prompt 11 — Smoke test end-to-end

> Verifica la integración del carrito admin:
>
> 1. Backend: `php artisan migrate` corrió e incluyó `cart_orders`. Confirma con `php artisan tinker` → `\Schema::hasTable('cart_orders')` debe ser `true`.
> 2. Backend: `php artisan route:list | grep cart-orders` debe mostrar `POST /cart-orders/enviar`.
> 3. Frontend: abre un chat en modo admin, abre el panel de Artículos, busca un artículo, selecciónalo, aprieta "Carrito". Debe aparecer en el mini panel del carrito con cantidad 1. Cambia la cantidad y verifica que el total se recalcula.
> 4. Frontend: deja el switch "con link de pago" APAGADO y aprieta "Enviar carrito al cliente". El cliente (WhatsApp) debe recibir el resumen con botones [Aceptar] [Cancelar].
> 5. Cliente aprieta **Aceptar**: revisa `storage/logs/laravel.log` y la tabla `microsip_documentos` — debe aparecer un pedido nuevo. El `cart_orders.status` debe quedar en `accepted`. El cliente recibe la confirmación.
> 6. Repite con el switch "con link de pago" ENCENDIDO. El cliente recibe [Pagar] [Cancelar]. Al apretar **Pagar**, recibe el link de Mercado Pago y `cart_orders.status` queda en `paying`.
> 7. Completa el pago en el sandbox de MP. Cuando llegue el webhook (`/webhook/mercadopago`), revisa que se cree el pedido en `microsip_documentos`, que `cart_orders.status` pase a `paid`, y que el cliente reciba la confirmación.
> 8. Prueba **Cancelar** en ambos casos: `cart_orders.status` debe quedar `cancelled` y el cliente recibe el aviso.
> 9. Idempotencia: aprieta el mismo botón dos veces (o reenvía el webhook). No debe duplicar pedidos ni mensajes.

---

## Notas finales

- **Cliente Microsip obligatorio**: para crear el pedido, el contacto debe tener un `cliente_id` Microsip ligado (vía `bot_contact_microsip_clientes`). Si no lo tiene, el `CartOrderToMicrosip::crear()` devuelve null y se avisa al cliente que un asesor lo contactará. Si quieres que el vendedor pueda asignar el cliente Microsip desde el panel antes de enviar el carrito, eso es una mejora aparte (ya existe `BotContactMicrosipCliente::METHOD_AGENT_SET` para ese caso).
- **Límite de 3 botones de WhatsApp**: Aceptar/Cancelar (2) y Pagar/Cancelar (2) están dentro del límite. Si en el futuro quieres los tres juntos (Aceptar + Pagar + Cancelar en un solo mensaje), también cabe (son 3), pero entonces el vendedor no decide el modo — lo decide el cliente. El diseño actual deja la decisión al vendedor con el switch.
- **Decisión A vs B del pago**: ver la VARIANTE al final del Prompt 7. Por defecto (B) el pedido Microsip se crea al confirmar el pago. Cambia a A si quieres registro del pedido aunque no se complete el pago.
- **Reintentos Microsip**: `aplicarPedido()` ya deja el documento en `microsip_documentos` con estatus `pendiente`/`error`/`enviado` y el job de reintento existente lo reprocesa. No hay que hacer nada extra para "seguir con lo mismo por si hay alguna falla" — ya está cubierto por la infraestructura que usa el flow.
- **Mensajes en el chat del agente**: cada mensaje que el sistema manda (botones, confirmaciones) se guarda en `messages` para que el vendedor vea la conversación completa. Si ves duplicados o falta algún campo, ajusta el `Message::create([...])` comparándolo con `WhatsappController::sendArticulos`.
