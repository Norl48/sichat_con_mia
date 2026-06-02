<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;

/**
 * Precio del mejor match de un articulo. El connector no expone "articulo
 * por id", asi que se resuelve por nombre/clave (mismo endpoint de busqueda).
 */
class ConsultarPrecioTool extends AbstractMicrosipAgentTool
{
    public function name(): string
    {
        return 'consultar_precio';
    }

    public function description(): string
    {
        return 'Devuelve el precio del articulo que mejor coincide con el texto. '
            . 'El precio depende del cliente identificado; nunca lo inventes.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'articulo' => [
                    'type' => 'string',
                    'description' => 'Nombre o clave del articulo a cotizar.',
                ],
            ],
            'required' => ['articulo'],
        ];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $termino = trim((string) ($arguments['articulo'] ?? ''));
        if ($termino === '') {
            return ['error' => 'Falta el articulo a cotizar.'];
        }

        $items = $this->searchArticulos($context, $termino, false, 1);
        if ($items === []) {
            return ['encontrado' => false];
        }
        $this->cacheArticulos($context, $items);

        $a = $items[0];

        return [
            'encontrado' => true,
            'articulo_id' => $a['articuloId'] ?? null,
            'clave' => $a['clave'] ?? null,
            'nombre' => $a['nombre'] ?? null,
            'unidad' => $a['unidad'] ?? null,
            'precio_con_iva' => $a['precioConImpuestos'] ?? $a['precio'] ?? null,
            'precio_base' => $a['precioBase'] ?? null,
        ];
    }
}
