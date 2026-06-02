<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;

/**
 * Busca articulos por nombre en el connector. Devuelve precio y existencia
 * (mismo endpoint y normalizacion que BuscarArticuloHandler). Solo lectura.
 */
class BuscarArticuloTool extends AbstractMicrosipAgentTool
{
    private const MAX = 8;

    public function name(): string
    {
        return 'buscar_articulo';
    }

    public function description(): string
    {
        return 'Busca articulos por nombre o palabra clave. Devuelve precio y existencia. '
            . 'Usala para encontrar productos y cotizar; no inventes precios ni stock. '
            . 'Si los resultados no son lo que el cliente pidio, reintenta con un termino mas '
            . 'especifico o una variante (marca, modelo, sinonimo, otra forma de escribirlo).';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'termino' => [
                    'type' => 'string',
                    'description' => 'Nombre o palabra clave del articulo a buscar.',
                ],
                'solo_con_existencia' => [
                    'type' => 'boolean',
                    'description' => 'Si es true, solo devuelve articulos con existencia mayor a cero.',
                ],
            ],
            'required' => ['termino'],
        ];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $termino = trim((string) ($arguments['termino'] ?? ''));
        if ($termino === '') {
            return ['error' => 'Falta el termino de busqueda.'];
        }

        $items = $this->searchArticulos(
            $context,
            $termino,
            !empty($arguments['solo_con_existencia']),
            self::MAX,
        );
        $this->cacheArticulos($context, $items);

        $articulos = array_map(static fn ($a) => [
            'articulo_id' => $a['articuloId'] ?? null,
            'clave' => $a['clave'] ?? null,
            'nombre' => $a['nombre'] ?? null,
            'unidad' => $a['unidad'] ?? null,
            'precio' => $a['precioConImpuestos'] ?? $a['precio'] ?? null,
            'existencia' => $a['existencia'] ?? null,
        ], array_slice($items, 0, self::MAX));

        return ['encontrados' => count($articulos), 'articulos' => $articulos];
    }
}
