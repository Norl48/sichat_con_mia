<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\Contracts\AgentTool;

/**
 * Devuelve el carrito actual de la ejecucion (solo lectura).
 */
class VerCarritoTool implements AgentTool
{
    public function name(): string
    {
        return 'ver_carrito';
    }

    public function description(): string
    {
        return 'Muestra el contenido actual del carrito (articulos, cantidades y total).';
    }

    public function parameters(): array
    {
        return ['type' => 'object', 'properties' => (object) [], 'required' => []];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $cart = $context->cart();
        $items = $cart['items'] ?? [];

        return [
            'vacio' => $items === [],
            'total' => $cart['total'] ?? 0,
            'articulos' => array_map(static fn ($i) => [
                'articulo_id' => $i['articulo_id'] ?? null,
                'nombre' => $i['nombre'] ?? null,
                'cantidad' => $i['cantidad'] ?? 0,
                'importe' => $i['importe'] ?? 0,
            ], $items),
        ];
    }
}
