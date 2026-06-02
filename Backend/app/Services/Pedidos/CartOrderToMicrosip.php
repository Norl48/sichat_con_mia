<?php
declare(strict_types=1);

namespace App\Services\Pedidos;

use App\Models\CartOrder;
use App\Models\Contact;
use App\Models\Microsip\MicrosipDocumento;
use App\Services\Microsip\MicrosipDocumentoService;
use Illuminate\Support\Facades\Log;

class CartOrderToMicrosip
{
    public function __construct(private MicrosipDocumentoService $documentoService) {}

    /**
     * Crea el pedido Microsip a partir de un CartOrder. Devuelve el documento
     * (estatus enviado / error / pendiente) o null si no hay cliente Microsip.
     */
    public function crear(CartOrder $cartOrder): ?MicrosipDocumento
    {
        $contact = Contact::with('microsipCliente')->find($cartOrder->contact_id);
        // La relacion en Contact.php se llama microsipCliente():
        //   public function microsipCliente() { return $this->hasOne(BotContactMicrosipCliente::class); }
        $clienteId = $contact?->microsipCliente?->cliente_id;

        // Fallback: si el contacto no tiene cliente Microsip ligado, usar el
        // cliente por defecto global (Configuracion > Microsip), igual que el
        // Agente IA y la busqueda de articulos.
        if ($clienteId === null || (int) $clienteId <= 0) {
            $default = config('microsip.catalogo.cliente_id');
            $clienteId = is_numeric($default) ? (int) $default : null;
            if ($clienteId === null || $clienteId <= 0) {
                Log::warning('cart_order.sin_cliente_microsip', ['cart_order_id' => $cartOrder->id]);
                return null;
            }
            Log::info('cart_order.cliente_default', [
                'cart_order_id' => $cartOrder->id,
                'cliente_id' => $clienteId,
            ]);
        }

        $renglones = $this->buildRenglones($cartOrder->items ?? []);
        if ($renglones === []) {
            Log::warning('cart_order.carrito_vacio', ['cart_order_id' => $cartOrder->id]);
            return null;
        }

        $renglonEnvio = $this->buildRenglonEnvio($cartOrder);
        if ($renglonEnvio !== null) {
            $renglones[] = $renglonEnvio;
        }

        $serie = trim((string) (env('MICROSIP_SERIE_CARRITO', 'PED'))) ?: 'PED';
        $body = $this->buildBody((int) $clienteId, $renglones, $serie, $cartOrder->created_by_user_id);

        return $this->documentoService->aplicarPedido($body, $serie, [
            'cliente_id' => (int) $clienteId,
            'contact_id' => $cartOrder->contact_id,
            'flow_execution_id' => null, // viene del panel admin, no de un flow
        ]);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function buildRenglones(array $items): array
    {
        $renglones = [];
        foreach ($items as $item) {
            $articuloId = $item['articulo_id'] ?? null;
            $unidades = (float) ($item['cantidad'] ?? 0);
            if ($articuloId === null || $unidades <= 0) {
                continue;
            }
            $precio = (float) ($item['precio'] ?? 0);
            $renglones[] = [
                'articuloId' => (int) $articuloId,
                'unidades' => $unidades,
                'precioUnitario' => $precio > 0 ? $precio : null,
                'pctjeDscto' => 0,
                'notas' => '',
            ];
        }
        return $renglones;
    }

    /**
     * Renglon del costo de envio: usa el articulo de envio configurado en
     * Configuracion Microsip (MICROSIP_CAT_ENVIO_ID). Devuelve null si no hay
     * costo de envio o si el articulo no esta configurado (se cobra igual via
     * el total, pero no entra como linea del pedido; queda registrado en log).
     *
     * @return array<string, mixed>|null
     */
    private function buildRenglonEnvio(CartOrder $cartOrder): ?array
    {
        $envio = (float) ($cartOrder->envio ?? 0);
        if ($envio <= 0) {
            return null;
        }

        $articuloEnvioId = is_numeric(env('MICROSIP_CAT_ENVIO_ID')) ? (int) env('MICROSIP_CAT_ENVIO_ID') : 0;
        if ($articuloEnvioId <= 0) {
            Log::warning('cart_order.envio_sin_articulo', [
                'cart_order_id' => $cartOrder->id,
                'envio' => $envio,
            ]);
            return null;
        }

        return [
            'articuloId' => $articuloEnvioId,
            'unidades' => 1,
            'precioUnitario' => $envio,
            'pctjeDscto' => 0,
            'notas' => 'Costo de envio',
        ];
    }

    /**
     * Mismas reglas que CrearPedidoHandler::buildBody (tipoDocto P, resolverPrecios false).
     * vendedorId/almacenId/sucursalId: usa los defaults de config Microsip.
     */
    private function buildBody(int $clienteId, array $renglones, string $serie, ?int $createdByUserId = null): array
    {
        // Prioridad: vendedor del consultor que creo el carrito → global de config.
        $vendedorId = 0;
        if ($createdByUserId !== null && $createdByUserId > 0) {
            $consultor = \App\Models\User::find($createdByUserId);
            if ($consultor && is_numeric($consultor->vendedor_microsip_id) && (int) $consultor->vendedor_microsip_id > 0) {
                $vendedorId = (int) $consultor->vendedor_microsip_id;
            }
        }
        if ($vendedorId === 0 && is_numeric(config('microsip.catalogo.vendedor_id'))) {
            $vendedorId = (int) config('microsip.catalogo.vendedor_id');
        }

        return array_filter([
            'fecha' => now()->toDateString(),
            'serie' => $serie,
            'tipoDocto' => 'P',
            'clienteId' => $clienteId,
            'dirConsigId' => 0,
            'almacenId' => is_numeric(env('MICROSIP_CAT_ALMACEN_ID')) ? (int) env('MICROSIP_CAT_ALMACEN_ID') : null,
            'sucursalId' => is_numeric(env('MICROSIP_CAT_SUCURSAL_ID')) ? (int) env('MICROSIP_CAT_SUCURSAL_ID') : 1,
            'tipoDscto' => 'P',
            'descuento' => 0,
            'ordenCompra' => '',
            'descripcion' => 'Pedido desde Sichat (panel admin)',
            'vendedorId' => $vendedorId,
            'imptoSustituidoId' => 0,
            'imptoSustitutoId' => 0,
            'monedaId' => 1,
            'resolverPrecios' => false,
            'renglones' => $renglones,
        ], static fn ($v) => $v !== null);
    }
}
