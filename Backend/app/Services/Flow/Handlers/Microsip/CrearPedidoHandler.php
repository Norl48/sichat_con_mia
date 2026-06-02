<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Models\Microsip\MicrosipDocumento;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Microsip\MicrosipDocumentoService;

/**
 * Crea un pedido en Microsip a partir del carrito.
 *
 * El envio + folio + persistencia los hace MicrosipDocumentoService: cada
 * intento queda en microsip_documentos (enviado / error / pendiente), visible
 * en el modulo admin y reintentable por el job.
 *
 * Precio: precioUnitario null + resolverPrecios true (Microsip resuelve el
 * precio oficial; el del carrito es con impuestos y duplicaria el IVA).
 *
 * Salidas: creado | cancelado | sin_cliente | carrito_vacio | error
 */
class CrearPedidoHandler extends AbstractMicrosipHandler
{
    private const BTN_SI = 'ms_pedido_si';
    private const BTN_NO = 'ms_pedido_no';

    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_CREAR_PEDIDO;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];

        $clienteId = $this->clienteId($execution);
        if ($clienteId === null || $clienteId <= 0) {
            $this->sendText($execution, $node, 'No pude identificar al cliente para crear el pedido.');

            return HandlerResult::advance('sin_cliente');
        }

        $renglones = $this->buildRenglones($execution->cart['items'] ?? []);
        if ($renglones === []) {
            $this->sendText($execution, $node, 'Tu carrito esta vacio, no hay nada que pedir.');

            return HandlerResult::advance('carrito_vacio');
        }

        $confirmar = (bool) ($payload['confirmar'] ?? true);
        if ($confirmar && $input === null) {
            $this->sendEnvelope($execution, $node, MessageEnvelope::buttons(
                $this->resumen($execution),
                [
                    ['id' => self::BTN_SI, 'title' => 'Confirmar'],
                    ['id' => self::BTN_NO, 'title' => 'Cancelar'],
                ],
            ));

            return HandlerResult::waitInput();
        }

        if ($confirmar && $input !== null && $input->selectionId === self::BTN_NO) {
            $this->sendText($execution, $node, 'Pedido cancelado.');

            return HandlerResult::advance('cancelado');
        }

        // No cortamos si falta vendedor: dejamos que el connector valide y que
        // el servicio persista el documento con el error real. Asi siempre
        // queda visible en el modulo (lo que el usuario pidio).
        $vendedorId = $this->resolveVendedorId($execution, $node);

        $serie = trim((string) ($payload['folio_serie'] ?? 'PED')) ?: 'PED';
        $body = $this->buildBody($node, $clienteId, $vendedorId, $renglones, $serie);

        $doc = app(MicrosipDocumentoService::class)->aplicarPedido($body, $serie, [
            'cliente_id' => $clienteId,
            'contact_id' => $execution->contact_id,
            'flow_execution_id' => $execution->id,
        ]);

        if ($doc->estatus !== MicrosipDocumento::ESTATUS_ENVIADO) {
            $this->sendText($execution, $node, $this->errorText($payload, $execution));

            return HandlerResult::advance('error');
        }

        $folio = (string) ($doc->folio ?? '');
        $texto = $this->interpolate(
            (string) ($payload['success_text'] ?? 'Pedido creado correctamente.'),
            $execution,
        );
        $texto = str_replace('{folio}', $folio, $texto);
        if ($folio !== '' && stripos($texto, $folio) === false) {
            $texto .= "\nFolio: {$folio}";
        }
        $this->sendText($execution, $node, $texto);

        // Vaciado directo: cartPatch usa array_replace_recursive y no puede
        // encoger el array de items (un patch vacio no los borra).
        $execution->cart = ['items' => [], 'total' => 0];

        return new HandlerResult(
            action: HandlerResult::ACTION_ADVANCE,
            sourceHandle: 'creado',
            contextPatch: [
                'pedido_folio' => $folio,
                'pedido_documento_id' => $doc->documento_id,
            ],
        );
    }

    private function errorText(array $payload, FlowExecution $execution): string
    {
        return $this->interpolate(
            (string) ($payload['error_text'] ?? 'No se pudo crear el pedido. Lo dejamos guardado y lo reintentamos.'),
            $execution,
        );
    }

    /**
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
            // resolverPrecios=false: se manda EXACTAMENTE el precio cotizado
            // (el que vio el cliente). Microsip NO lo recalcula.
            $precio = (float) ($item['precio'] ?? $item['precio_base'] ?? 0);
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
     * vendedorId viene del cliente (CLIENTES.VENDEDOR_ID, lo deja IdentificarCliente
     * en contexto). Si el cliente no tiene vendedor o se uso el cliente por
     * defecto, se cae al vendedor por defecto configurado en el nodo.
     */
    private function resolveVendedorId(FlowExecution $execution, FlowNode $node): int
    {
        $delCliente = $execution->context['cliente_vendedor_id'] ?? null;
        if (is_numeric($delCliente) && (int) $delCliente > 0) {
            return (int) $delCliente;
        }

        $delNodo = $node->payload['vendedor_id'] ?? null;

        return is_numeric($delNodo) ? (int) $delNodo : 0;
    }

    /**
     * Body sin 'folio': el connector lo arma con serie + tipoDocto.
     * tipoDocto siempre 'P' para pedido. resolverPrecios=false: se respeta
     * el precio cotizado que mandamos por renglon.
     */
    private function buildBody(FlowNode $node, int $clienteId, int $vendedorId, array $renglones, string $serie): array
    {
        $payload = $node->payload ?? [];

        return array_filter([
            'fecha' => now()->toDateString(),
            'serie' => $serie,
            'tipoDocto' => 'P',
            'clienteId' => $clienteId,
            'dirConsigId' => (int) ($payload['dir_consig_id'] ?? 0),
            'almacenId' => $this->almacenId($node),
            'sucursalId' => $this->sucursalId($node) ?? 1,
            'tipoDscto' => (string) ($payload['tipo_dscto'] ?? 'P'),
            'descuento' => 0,
            'ordenCompra' => (string) ($payload['orden_compra'] ?? ''),
            'descripcion' => $payload['descripcion'] ?? 'Pedido desde Sichat',
            'vendedorId' => $vendedorId,
            'imptoSustituidoId' => 0,
            'imptoSustitutoId' => 0,
            'monedaId' => (int) ($payload['moneda_id'] ?? 1),
            'resolverPrecios' => false,
            'renglones' => $renglones,
        ], static fn ($v) => $v !== null);
    }

    private function resumen(FlowExecution $execution): string
    {
        $lineas = ['Confirmas tu pedido?'];
        foreach ($execution->cart['items'] ?? [] as $item) {
            $cantidad = (int) ($item['cantidad'] ?? 1);
            $nombre = $item['nombre'] ?? 'Articulo';
            $lineas[] = "{$cantidad} x {$nombre}";
        }
        $total = number_format((float) ($execution->cart['total'] ?? 0), 2);
        $lineas[] = "Total: \${$total}";

        return implode("\n", $lineas);
    }
}
