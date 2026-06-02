<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\Contracts\AgentTool;

/**
 * Agrega un articulo (ya buscado/cacheado) al carrito de la ejecucion.
 * Misma estructura de item y total que AgregarCarritoHandler::appendItem.
 */
class AgregarCarritoTool implements AgentTool
{
    public function name(): string
    {
        return 'agregar_carrito';
    }

    public function description(): string
    {
        return 'Agrega un articulo al carrito. Usa el articulo_id que devolvio '
            . 'buscar_articulo o consultar_precio (debe haberse buscado antes).';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'articulo_id' => ['type' => 'integer', 'description' => 'Id del articulo (de buscar_articulo).'],
                'cantidad' => ['type' => 'integer', 'description' => 'Cantidad a agregar. Default 1.'],
            ],
            'required' => ['articulo_id'],
        ];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $articuloId = (int) ($arguments['articulo_id'] ?? 0);
        $cantidad = max(1, (int) ($arguments['cantidad'] ?? 1));

        $articulo = $context->context()['_ms_articulos'][(string) $articuloId] ?? null;
        if (!is_array($articulo)) {
            return ['error' => 'Ese articulo no esta en memoria. Busca el articulo primero con buscar_articulo.'];
        }

        $cart = $context->execution->cart ?? [];
        $items = $cart['items'] ?? [];

        $precio = (float) ($articulo['precioConImpuestos'] ?? $articulo['precio'] ?? 0);
        $precioBase = (float) ($articulo['precioBase'] ?? 0);

        $items[] = [
            'articulo_id' => $articulo['articuloId'] ?? $articuloId,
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
        $context->execution->cart = $cart;

        return [
            'agregado' => true,
            'articulo' => $articulo['nombre'] ?? 'Articulo',
            'cantidad' => $cantidad,
            'total_carrito' => $cart['total'],
            'lineas' => count($items),
        ];
    }
}
