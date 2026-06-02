<?php

declare(strict_types=1);

namespace App\Services\Microsip;

use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP para los endpoints /api/bot/* de Backend_microsip.
 *
 * Conecta a la instancia local de Microsip a traves del puente PHP.
 *
 * Variables env (config/microsip.php):
 *  - URL_MICROSIP   : URL base del puente. Ya incluye el segmento /api, por eso
 *                     las rutas de este cliente son /bot/... y no /api/bot/...
 *  - TOKEN_MICROSIP : JWT que viaja en el header API-KEY (auth backend-a-backend,
 *                     validado por el middleware checkApiToken de Backend_microsip).
 */
class MicrosipBotClient
{
    private const TIMEOUT_SYNC = 15;       // segundos para llamadas de sync
    private const TIMEOUT_LIVE = 5;        // segundos para llamadas en vivo durante conversacion
    private const RETRY_TIMES = 2;
    private const RETRY_DELAY_MS = 500;

    public function __construct(
        private string $baseUrl,
        private string $apiKey,
    ) {}

    /**
     * Factory que arma el cliente desde config.
     * Registrado como singleton en MicrosipServiceProvider.
     */
    public static function fromConfig(): self
    {
        $url = config('microsip.url');
        $key = config('microsip.api_key');

        if (empty($url) || empty($key)) {
            throw new MicrosipBridgeException(
                'MicrosipBotClient mal configurado: falta URL_MICROSIP o TOKEN_MICROSIP en env'
            );
        }

        return new self(rtrim((string) $url, '/'), (string) $key);
    }

    // --- Endpoints ---

    public function gruposLineas(?string $modifiedSince = null): array
    {
        return $this->getDataset('/bot/grupos_lineas', array_filter([
            'modified_since' => $modifiedSince,
        ]), self::TIMEOUT_SYNC);
    }

    public function lineasArticulos(?int $grupoId = null, ?string $modifiedSince = null): array
    {
        return $this->getDataset('/bot/lineas_articulos', array_filter([
            'grupo_id' => $grupoId,
            'modified_since' => $modifiedSince,
        ]), self::TIMEOUT_SYNC);
    }

    public function articulosSync(?int $lineaId = null, ?string $modifiedSince = null, int $limit = 500, int $offset = 0): array
    {
        return $this->getDataset('/bot/articulos_sync', array_filter([
            'linea_id' => $lineaId,
            'modified_since' => $modifiedSince,
            'limit' => $limit,
            'offset' => $offset,
        ], static fn ($v) => $v !== null), self::TIMEOUT_SYNC);
    }

    public function clavesArticulos(?int $articuloId = null, ?string $clave = null, ?array $articuloIds = null): array
    {
        $params = array_filter([
            'articulo_id' => $articuloId,
            'clave' => $clave,
        ]);
        if (!empty($articuloIds)) {
            $params['articulo_ids'] = implode(',', array_map('intval', $articuloIds));
        }
        return $this->getDataset('/bot/claves_articulos', $params, self::TIMEOUT_SYNC);
    }

    public function preciosEmpresa(): array
    {
        return $this->getDataset('/bot/precios_empresa', [], self::TIMEOUT_SYNC);
    }

    public function precioArticuloCliente(int $clienteId, int $articuloId, ?string $fechaVenta = null, int $sucursalId = 0): array
    {
        return $this->getDataset('/bot/precio_articulo_cliente', array_filter([
            'cliente_id' => $clienteId,
            'articulo_id' => $articuloId,
            'fecha_venta' => $fechaVenta,
            'sucursal_id' => $sucursalId,
        ], static fn ($v) => $v !== null), self::TIMEOUT_LIVE);
    }

    public function precioConImpuestos(int $articuloId, float $precio, string $operacion = 'P', array $options = []): array
    {
        $params = array_merge([
            'articulo_id' => $articuloId,
            'precio' => $precio,
            'operacion' => $operacion,
            'cargar_sun' => 'S',
            'sucursal_id' => 0,
        ], $options);
        return $this->getDataset('/bot/precio_con_impuestos', $params, self::TIMEOUT_LIVE);
    }

    public function precioLista(int $articuloId): array
    {
        return $this->getDataset('/bot/precio_lista', ['articulo_id' => $articuloId], self::TIMEOUT_LIVE);
    }

    public function precioListaBatch(array $articuloIds): array
    {
        return $this->getDataset('/bot/precio_lista', [
            'articulo_ids' => implode(',', array_map('intval', $articuloIds)),
        ], self::TIMEOUT_SYNC);
    }

    public function clientesBuscarPorTelefono(string $telefono): array
    {
        return $this->getDataset('/bot/clientes/buscar', ['telefono' => $telefono], self::TIMEOUT_LIVE);
    }

    public function clientesBuscarPorRfc(string $rfc): array
    {
        return $this->getDataset('/bot/clientes/buscar', ['rfc' => $rfc], self::TIMEOUT_LIVE);
    }

    // --- Helpers privados ---

    private function getDataset(string $path, array $params, int $timeout): array
    {
        $response = $this->client($timeout)->get($this->baseUrl . $path, $params);

        if ($response->failed()) {
            $this->throwAppropriate($response, $path);
        }

        $json = $response->json();

        // Envelope del proyecto: { status, message, dataset }
        if (!is_array($json) || !array_key_exists('dataset', $json)) {
            throw new MicrosipBridgeException(
                "Respuesta invalida de {$path}: falta 'dataset' en el envelope",
                ['response' => $json]
            );
        }

        // El dataset interno tiene { data, count, took_ms, ... }
        $dataset = $json['dataset'];
        if (!is_array($dataset)) {
            throw new MicrosipBridgeException("dataset no es array en {$path}");
        }

        return $dataset;
    }

    private function client(int $timeout): PendingRequest
    {
        return Http::withHeaders([
                'API-KEY' => $this->apiKey,
                'Accept' => 'application/json',
            ])
            ->timeout($timeout)
            ->retry(self::RETRY_TIMES, self::RETRY_DELAY_MS, function ($exception) {
                // Reintentar solo en errores de red o 5xx; no en 4xx (input invalido).
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response?->status() ?? 0) >= 500);
            }, throw: false);
    }

    private function throwAppropriate(Response $response, string $path): never
    {
        $status = $response->status();
        $bodyTrunc = mb_substr((string) $response->body(), 0, 500);

        Log::error('MicrosipBotClient request failed', [
            'path' => $path,
            'status' => $status,
            'body' => $bodyTrunc,
        ]);

        if ($status === 0 || $status >= 500) {
            throw new MicrosipBridgeUnavailableException(
                "Puente Microsip no disponible (status {$status}) en {$path}",
                ['response_excerpt' => $bodyTrunc]
            );
        }

        throw new MicrosipBridgeException(
            "Puente Microsip respondio error {$status} en {$path}",
            ['response_excerpt' => $bodyTrunc]
        );
    }
}
