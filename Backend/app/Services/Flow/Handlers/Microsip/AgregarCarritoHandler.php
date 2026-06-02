<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;

/**
 * Agrega el articulo elegido al carrito de la ejecucion.
 *
 * Si payload.confirmar, pide confirmacion con botones antes de agregar.
 * El carrito vive en FlowExecution.cart (mismo patron que el mock).
 *
 * Salidas: agregado | cancelado | no_encontrado
 */
class AgregarCarritoHandler extends AbstractMicrosipHandler
{
    private const BTN_SI = 'ms_cart_si';
    private const BTN_NO = 'ms_cart_no';

    public function type(): string
    {
        return FlowNode::TYPE_MICROSIP_AGREGAR_CARRITO;
    }

    protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult
    {
        $payload = $node->payload ?? [];
        $articulo = $this->resolveArticulo($execution, $node);

        if ($articulo === null) {
            $this->sendText($execution, $node, 'No tengo un articulo para agregar. Busca uno primero.');

            return HandlerResult::advance('no_encontrado');
        }

        $cantidad = $this->resolveCantidad($execution, $node);
        $confirmar = (bool) ($payload['confirmar'] ?? false);

        if ($confirmar && $input === null) {
            $nombre = $articulo['nombre'] ?? 'el articulo';
            $this->sendEnvelope($execution, $node, MessageEnvelope::buttons(
                "Agregar {$cantidad} x {$nombre} al carrito?",
                [
                    ['id' => self::BTN_SI, 'title' => 'Si, agregar'],
                    ['id' => self::BTN_NO, 'title' => 'No'],
                ],
            ));

            return HandlerResult::waitInput();
        }

        if ($confirmar && $input !== null && $input->selectionId === self::BTN_NO) {
            return HandlerResult::advance('cancelado');
        }

        $cart = $this->appendItem($execution->cart ?? [], $articulo, $cantidad);

        $successText = $this->interpolate(
            (string) ($payload['success_text'] ?? 'Agregado al carrito.'),
            $execution,
        );
        $this->sendText($execution, $node, $successText);

        return new HandlerResult(
            action: HandlerResult::ACTION_ADVANCE,
            sourceHandle: 'agregado',
            cartPatch: $cart,
        );
    }

    private function resolveArticulo(FlowExecution $execution, FlowNode $node): ?array
    {
        $articuloId = $this->resolveArticuloId($node, $execution);
        if ($articuloId !== null) {
            $cached = $this->cachedArticulo($execution, $articuloId);
            if ($cached !== null) {
                return $cached;
            }
        }

        $fromContext = $execution->context['articulo'] ?? null;

        return is_array($fromContext) ? $fromContext : null;
    }

    private function resolveCantidad(FlowExecution $execution, FlowNode $node): int
    {
        $path = (string) ($node->payload['cantidad_from'] ?? 'context.cantidad');
        $value = $this->resolvePath($execution, $path);
        $cantidad = is_numeric($value) ? (int) $value : 1;

        return max(1, $cantidad);
    }

    private function appendItem(array $cart, array $articulo, int $cantidad): array
    {
        $items = $cart['items'] ?? [];
        // precio = con IVA (para mostrar al cliente / totales del carrito).
        // precio_base = sin IVA (lo que se manda al pedido en Microsip; el
        // documento le vuelve a aplicar el IVA y queda igual al cotizado).
        $precio = (float) ($articulo['precioConImpuestos'] ?? $articulo['precio'] ?? 0);
        $precioBase = (float) ($articulo['precioBase'] ?? 0);

        $items[] = [
            'articulo_id' => $articulo['articuloId'] ?? null,
            'clave' => $articulo['clave'] ?? null,
            'nombre' => $articulo['nombre'] ?? 'Articulo',
            'unidad' => $articulo['unidad'] ?? null,
            'cantidad' => $cantidad,
            'precio' => $precio,
            'precio_base' => $precioBase,
            'importe' => round($precio * $cantidad, 2),
        ];

        $cart['items'] = $items;
        $cart['total'] = round(array_sum(array_column($items, 'importe')), 2);

        return $cart;
    }
}
