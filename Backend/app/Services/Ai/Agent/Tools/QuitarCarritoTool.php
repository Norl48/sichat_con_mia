<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\Contracts\AgentTool;

/**
 * Quita del carrito la primera linea que coincida con el articulo_id y
 * recalcula el total. Mutacion directa (igual que QuitarCarritoHandler).
 */
class QuitarCarritoTool implements AgentTool
{
    public function name(): string
    {
        return 'quitar_carrito';
    }

    public function description(): string
    {
        return 'Quita un articulo del carrito por su articulo_id.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'articulo_id' => ['type' => 'integer', 'description' => 'Id del articulo a quitar.'],
            ],
            'required' => ['articulo_id'],
        ];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $articuloId = (int) ($arguments['articulo_id'] ?? 0);
        $cart = $context->execution->cart ?? [];
        $items = $cart['items'] ?? [];

        $removedName = null;
        foreach ($items as $idx => $item) {
            if ((int) ($item['articulo_id'] ?? 0) === $articuloId) {
                $removedName = $item['nombre'] ?? 'Articulo';
                unset($items[$idx]);
                $items = array_values($items);
                break;
            }
        }

        if ($removedName === null) {
            return ['quitado' => false, 'motivo' => 'no estaba en el carrito'];
        }

        $cart['items'] = $items;
        $cart['total'] = round(array_sum(array_column($items, 'importe')), 2);
        $context->execution->cart = $cart;

        return [
            'quitado' => true,
            'articulo' => $removedName,
            'total_carrito' => $cart['total'],
            'lineas' => count($items),
        ];
    }
}
