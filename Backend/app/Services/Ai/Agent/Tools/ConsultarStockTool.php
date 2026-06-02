<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Microsip\Search\ArticuloSearch;

/**
 * Existencia de un articulo. Usa el catalogo (/api/catalog/articulos con
 * incluirExistencia=true) que devuelve la existencia por articulo. NO usa
 * /api/inventario/existencias (contrato distinto/inestable).
 */
class ConsultarStockTool extends AbstractMicrosipAgentTool
{
    public function name(): string
    {
        return 'consultar_stock';
    }

    public function description(): string
    {
        return 'Devuelve la existencia disponible de un articulo. Pasa el articulo_id '
            . 'de buscar_articulo. No inventes existencias.';
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'articulo_id' => [
                    'type' => 'integer',
                    'description' => 'Id del articulo (campo articulo_id de buscar_articulo).',
                ],
                'articulo' => [
                    'type' => 'string',
                    'description' => 'Nombre o clave del articulo (opcional si ya diste articulo_id).',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments, AgentContext $context): array
    {
        $articuloId = (int) ($arguments['articulo_id'] ?? 0);
        $cached = $articuloId > 0 ? $this->cachedArticulo($context, $articuloId) : null;

        $termino = trim((string) ($arguments['articulo'] ?? ''));
        if ($termino === '' && is_array($cached)) {
            $termino = trim((string) ($cached['nombre'] ?? $cached['clave'] ?? ''));
        }
        if ($termino === '') {
            return ['error' => 'Indica el articulo. Busca primero con buscar_articulo.'];
        }

        $clienteId = $context->clienteId();
        $base = array_filter([
            'campoBusqueda' => 'NOMBRE',
            'page' => 1,
            'pageSize' => 5,
            'clienteId' => $clienteId,
            'almacenId' => $this->nodeInt($context, 'almacen_id'),
            'sucursalId' => $this->nodeInt($context, 'sucursal_id'),
            'precioEmpresaId' => $this->nodeInt($context, 'precio_empresa_id'),
            'fecha' => now()->toDateString(),
            'soloConPrecio' => $clienteId !== null && $clienteId > 0,
            'incluirExistencia' => true,
        ], static fn ($v) => $v !== null);

        $items = [];
        foreach (ArticuloSearch::clauses($termino) as $clause) {
            $items = $this->connector->buscarArticulos(array_merge($base, $clause))['items'] ?? [];
            if ($items !== []) {
                break;
            }
        }

        $match = null;
        if ($articuloId > 0) {
            foreach ($items as $a) {
                if ((int) ($a['articuloId'] ?? 0) === $articuloId) {
                    $match = $a;
                    break;
                }
            }
        }
        $match ??= $items[0] ?? null;

        if ($match === null) {
            return ['encontrado' => false];
        }

        $existencia = (float) ($match['existencia'] ?? 0);

        return [
            'encontrado' => true,
            'articulo_id' => $match['articuloId'] ?? null,
            'clave' => $match['clave'] ?? null,
            'nombre' => $match['nombre'] ?? null,
            'existencia' => $existencia,
            'disponible' => $existencia > 0,
        ];
    }
}
