<?php
declare(strict_types=1);

namespace App\Services\Ai\Agent\Tools;

use App\Services\Ai\Agent\AgentContext;
use App\Services\Ai\Agent\Contracts\AgentTool;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use App\Services\Microsip\Search\ArticuloSearch;

/**
 * Base de las herramientas de solo lectura que envuelven el connector
 * Microsip (Fase 1). El connector se inyecta; las excepciones las maneja el
 * loop del agente (AgentNodeHandler) para no romper el flujo.
 */
abstract class AbstractMicrosipAgentTool implements AgentTool
{
    public function __construct(
        protected MicrosipConnectorClient $connector,
    ) {}

    /**
     * Lee un entero del payload del nodo (ej. almacen_id), o null.
     */
    protected function nodeInt(AgentContext $context, string $key): ?int
    {
        $value = $context->nodePayload()[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Microsip guarda telefonos locales; WhatsApp trae lada de pais. La
     * busqueda es CONTAINING: se usan los ultimos 10 digitos.
     */
    protected function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        return mb_strlen($digits) > 10 ? mb_substr($digits, -10) : $digits;
    }

    /**
     * Busca articulos en el connector con el mismo criterio que el flujo por
     * pasos (termino normalizado y red de seguridad con el texto crudo).
     * Centraliza la busqueda de buscar_articulo y consultar_precio.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function searchArticulos(
        AgentContext $context,
        string $termino,
        bool $soloConExistencia,
        int $pageSize,
    ): array {
        $clienteId = $context->clienteId();

        // existencia_modo del nodo. El connector EXIGE que soloConExistencia
        // venga con incluirExistencia=true; nunca se combina con
        // incluirExistencia=false (da 400 INVALID_SEARCH). En 'no_calcular'
        // no se puede filtrar por stock, asi que el arg de la tool se ignora.
        $modo = (string) ($context->nodePayload()['existencia_modo'] ?? 'todas');
        $existencia = match ($modo) {
            'con' => ['soloConExistencia' => true, 'incluirExistencia' => true],
            'no_calcular' => ['incluirExistencia' => false],
            default => [],
        };
        if ($soloConExistencia && $modo !== 'no_calcular') {
            $existencia['soloConExistencia'] = true;
            $existencia['incluirExistencia'] = true;
        }

        $base = array_filter(array_merge([
            'campoBusqueda' => 'NOMBRE',
            'page' => 1,
            'pageSize' => $pageSize,
            'clienteId' => $clienteId,
            'almacenId' => $this->nodeInt($context, 'almacen_id'),
            'sucursalId' => $this->nodeInt($context, 'sucursal_id'),
            'precioEmpresaId' => $this->nodeInt($context, 'precio_empresa_id'),
            'fecha' => now()->toDateString(),
            'soloConPrecio' => $clienteId !== null && $clienteId > 0,
        ], $existencia), static fn ($v) => $v !== null);

        foreach (ArticuloSearch::clauses($termino) as $clause) {
            $items = $this->connector->buscarArticulos(array_merge($base, $clause))['items'] ?? [];
            if ($items !== []) {
                return $items;
            }
        }

        return [];
    }

    /**
     * Cachea articulos en el contexto (mismo convenio _ms_articulos que los
     * handlers Microsip) para que agregar_carrito pueda recuperar el articulo
     * completo por id sin un endpoint "articulo por id".
     *
     * @param array<int, array<string, mixed>> $items
     */
    protected function cacheArticulos(AgentContext $context, array $items): void
    {
        if ($items === []) {
            return;
        }

        $ctx = $context->execution->context ?? [];
        $cache = $ctx['_ms_articulos'] ?? [];
        foreach ($items as $articulo) {
            $id = $articulo['articuloId'] ?? null;
            if ($id !== null) {
                $cache[(string) $id] = $articulo;
            }
        }
        $ctx['_ms_articulos'] = $cache;
        $context->execution->context = $ctx;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function cachedArticulo(AgentContext $context, int $articuloId): ?array
    {
        $cached = $context->context()['_ms_articulos'][(string) $articuloId] ?? null;

        return is_array($cached) ? $cached : null;
    }
}
