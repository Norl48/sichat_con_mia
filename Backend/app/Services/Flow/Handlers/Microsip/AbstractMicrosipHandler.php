<?php
declare(strict_types=1);

namespace App\Services\Flow\Handlers\Microsip;

use App\Models\Flow\FlowExecution;
use App\Models\Flow\FlowNode;
use App\Services\Flow\DTOs\HandlerResult;
use App\Services\Flow\DTOs\MessageEnvelope;
use App\Services\Flow\DTOs\UserInput;
use App\Services\Flow\Drivers\ChannelDriverRegistry;
use App\Services\Flow\FlowExecutionTracker;
use App\Services\Flow\Handlers\BaseNodeHandler;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;
use Illuminate\Support\Facades\Log;

/**
 * Base de los handlers Microsip que pegan al connector real.
 *
 * Garantiza dos invariantes del plan de integracion:
 *  - En el canal de simulacion (modo mock) se delega al MicrosipMockHandler,
 *    para no tocar Microsip al probar un flujo en el editor.
 *  - Si el connector no responde o devuelve error, el flujo no se rompe: se
 *    avisa al usuario y se avanza por la salida 'microsip_error'.
 */
abstract class AbstractMicrosipHandler extends BaseNodeHandler
{
    public function __construct(
        ChannelDriverRegistry $drivers,
        FlowExecutionTracker $tracker,
        protected MicrosipConnectorClient $connector,
    ) {
        parent::__construct($drivers, $tracker);
    }

    final public function handle(FlowExecution $execution, FlowNode $node, ?UserInput $input = null): HandlerResult
    {
        if ($this->isSimulationMock($execution)) {
            return (new MicrosipMockHandler($this->drivers, $this->tracker, $this->type()))
                ->handle($execution, $node, $input);
        }

        try {
            return $this->handleReal($execution, $node, $input);
        } catch (MicrosipBridgeUnavailableException | MicrosipBridgeException $e) {
            Log::warning('Handler Microsip degradado por error del connector', [
                'node_type' => $this->type(),
                'node_id' => $node->id,
                'error' => $e->getMessage(),
            ]);

            $envelope = MessageEnvelope::text(
                'No pudimos consultar Microsip en este momento. Intenta de nuevo en unos minutos.'
            );
            $messageId = $this->sendOrFail($execution, $node, $envelope);
            $this->tracker->recordSent($execution, $node, $envelope, $messageId);

            return HandlerResult::advance(sourceHandle: 'microsip_error');
        }
    }

    abstract protected function handleReal(FlowExecution $execution, FlowNode $node, ?UserInput $input): HandlerResult;

    protected function sendText(FlowExecution $execution, FlowNode $node, string $text): void
    {
        $this->sendEnvelope($execution, $node, MessageEnvelope::text($text));
    }

    protected function sendEnvelope(FlowExecution $execution, FlowNode $node, MessageEnvelope $envelope): void
    {
        $messageId = $this->sendOrFail($execution, $node, $envelope);
        $this->tracker->recordSent($execution, $node, $envelope, $messageId);
    }

    protected function isSimulationMock(FlowExecution $execution): bool
    {
        return $execution->channel === 'simulation'
            && ($execution->context['simulation_mode'] ?? 'mock') === 'mock';
    }

    // --- Parametros del agente de ventas ---
    //
    // Se configuran exclusivamente en el propio nodo (payload). No hay default
    // global. Si no hay id numerico (ej. 'consolidado'), devuelve null.

    protected function almacenId(FlowNode $node): ?int
    {
        return $this->nodeIntParam($node, 'almacen_id');
    }

    protected function sucursalId(FlowNode $node): ?int
    {
        return $this->nodeIntParam($node, 'sucursal_id');
    }

    protected function precioEmpresaId(FlowNode $node): ?int
    {
        return $this->nodeIntParam($node, 'precio_empresa_id');
    }

    private function nodeIntParam(FlowNode $node, string $key): ?int
    {
        $value = $node->payload[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Mapea las opciones del nodo (precio_modo / existencia_modo) a los params
     * del connector. OJO: soloConPrecio=true exige clienteId (si no, 400).
     *
     * @param array<string, mixed> $payload
     * @return array<string, bool>
     */
    protected function filtrosPrecioExistencia(array $payload, ?int $clienteId): array
    {
        $out = [
            'soloConPrecio' => match ($payload['precio_modo'] ?? 'auto') {
                'con' => true,
                'sin' => false,
                default => $clienteId !== null && $clienteId > 0,
            },
        ];

        switch ($payload['existencia_modo'] ?? 'todas') {
            case 'con':
                $out['soloConExistencia'] = true;
                break;
            case 'sin':
                $out['soloConExistencia'] = false;
                break;
            case 'no_calcular':
                $out['incluirExistencia'] = false;
                break;
        }

        return $out;
    }

    protected function clienteId(FlowExecution $execution): ?int
    {
        $value = $execution->context['cliente_id'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    // --- Articulos en contexto ---

    /**
     * Resuelve un id de articulo desde un payload tipo 'context.articulo_id'.
     */
    protected function resolveArticuloId(
        FlowNode $node,
        FlowExecution $execution,
        string $payloadKey = 'articulo_id_from',
        string $default = 'context.articulo_id',
    ): ?int {
        $path = (string) ($node->payload[$payloadKey] ?? $default);
        $value = $this->resolvePath($execution, $path);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Lee un valor por ruta 'context.x' / 'cart.y'. Si no trae prefijo, asume context.
     */
    protected function resolvePath(FlowExecution $execution, string $path): mixed
    {
        $source = [
            'context' => $execution->context ?? [],
            'cart' => $execution->cart ?? [],
        ];

        if (!str_contains($path, '.')) {
            $path = 'context.' . $path;
        }

        return data_get($source, $path);
    }

    /**
     * Devuelve el patch de contexto para cachear un articulo (el connector no
     * tiene 'articulo por id', asi que se guarda al listarlo/elegirlo).
     */
    protected function cacheArticulosPatch(array $articulos): array
    {
        $cache = [];
        foreach ($articulos as $art) {
            $id = $art['articuloId'] ?? null;
            if ($id !== null) {
                $cache[(string) $id] = $art;
            }
        }

        return $cache === [] ? [] : ['_ms_articulos' => $cache];
    }

    protected function cachedArticulo(FlowExecution $execution, int $articuloId): ?array
    {
        $cached = $execution->context['_ms_articulos'][(string) $articuloId] ?? null;

        return is_array($cached) ? $cached : null;
    }

    /**
     * Construye filas de lista WhatsApp a partir de articulos del connector.
     *
     * @return array<int, array{id: string, title: string, description: string}>
     */
    protected function articuloRows(array $items, bool $mostrarImpuestos = true, int $max = 10): array
    {
        $rows = [];
        foreach (array_slice($items, 0, $max) as $art) {
            $precio = $mostrarImpuestos
                ? ($art['precioConImpuestos'] ?? $art['precio'] ?? 0)
                : ($art['precioBase'] ?? $art['precio'] ?? 0);
            $existencia = $art['existencia'] ?? null;
            $desc = '$' . number_format((float) $precio, 2);
            if ($existencia !== null) {
                $desc .= ' | Stock: ' . (int) $existencia;
            }

            $rows[] = [
                'id' => 'art:' . ($art['articuloId'] ?? ''),
                'title' => $this->truncate((string) ($art['nombre'] ?? 'Articulo'), 24),
                'description' => $this->truncate($desc, 72),
            ];
        }

        return $rows;
    }

    protected function truncate(string $value, int $length): string
    {
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 1) . '…' : $value;
    }
}
