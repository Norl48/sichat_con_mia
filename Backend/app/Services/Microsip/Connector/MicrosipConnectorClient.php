<?php

declare(strict_types=1);

namespace App\Services\Microsip\Connector;

use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP para el Microsip Connector local (servicio /api/*).
 *
 * Distinto del MicrosipBotClient: este consume el connector que se configura
 * en Configuracion > API de Microsip. Usa el envoltorio {status, data, error}
 * y el header X-Api-Key.
 *
 * Config (config/microsip.php):
 *  - URL_MICROSIP   : raiz del connector (ej. http://127.0.0.1:5190). Este
 *                     cliente le agrega las rutas /api/...
 *  - TOKEN_MICROSIP : valor del header X-Api-Key.
 */
class MicrosipConnectorClient
{
    private const TIMEOUT = 6;
    private const RETRY_TIMES = 2;
    private const RETRY_DELAY_MS = 400;

    public function __construct(
        private string $baseUrl,
        private string $apiKey,
    ) {}

    /**
     * Factory desde config. Registrado como singleton en MicrosipServiceProvider.
     */
    public static function fromConfig(): self
    {
        $url = config('microsip.url');
        $key = config('microsip.api_key');

        if (empty($url) || empty($key)) {
            throw new MicrosipBridgeException(
                'MicrosipConnectorClient mal configurado: falta URL_MICROSIP o TOKEN_MICROSIP'
            );
        }

        return new self(rtrim((string) $url, '/'), (string) $key);
    }

    // --- Catalogo ---

    public function almacenes(int $page = 1, int $pageSize = 100): array
    {
        return $this->getData('/api/catalog/almacenes', ['page' => $page, 'pageSize' => $pageSize]);
    }

    public function sucursales(int $page = 1, int $pageSize = 100): array
    {
        return $this->getData('/api/catalog/sucursales', ['page' => $page, 'pageSize' => $pageSize]);
    }

    public function vendedores(int $page = 1, int $pageSize = 100): array
    {
        return $this->getData('/api/catalog/vendedores', ['page' => $page, 'pageSize' => $pageSize]);
    }

    /**
     * Busca clientes por clave y/o telefono (CONTAINING). Sin filtros lista activos.
     */
    public function clientes(?string $clave = null, ?string $telefono = null, int $page = 1, int $pageSize = 10): array
    {
        return $this->getData('/api/catalog/clientes', array_filter([
            'clave' => $clave,
            'telefono' => $telefono,
            'page' => $page,
            'pageSize' => $pageSize,
        ], static fn ($v) => $v !== null && $v !== ''));
    }

    public function gruposLineas(int $page = 1, int $pageSize = 100): array
    {
        return $this->getData('/api/catalog/grupos-lineas', ['page' => $page, 'pageSize' => $pageSize]);
    }

    public function lineasArticulos(int $grupoLineaId = 0, int $page = 1, int $pageSize = 100): array
    {
        return $this->getData('/api/catalog/lineas-articulos', [
            'grupoLineaId' => $grupoLineaId,
            'page' => $page,
            'pageSize' => $pageSize,
        ]);
    }

    /**
     * Busqueda de articulos con precio + existencia. El body define cliente,
     * almacen, sucursal y termino de busqueda.
     */
    public function buscarArticulos(array $body): array
    {
        return $this->postData('/api/catalog/articulos', $body);
    }

    public function articulosPorLinea(array $body): array
    {
        return $this->postData('/api/catalog/articulos/por-linea', $body);
    }

    // --- Query registry ---

    /**
     * Ejecuta una consulta del registry (ej. 'articulo_por_clave'). Devuelve
     * data con { queryKey, rowCount, rows: [...] } (claves en MAYUSCULAS).
     */
    public function queryExecute(string $queryKey, array $parameters, ?int $maxRows = null): array
    {
        $body = [
            'queryKey' => $queryKey,
            'parameters' => $parameters,
        ];
        if ($maxRows !== null) {
            $body['maxRows'] = $maxRows;
        }

        return $this->postData('/api/query/execute', $body);
    }

    // --- Inventario ---

    public function existencias(array $query): array
    {
        return $this->getData('/api/inventario/existencias', $query);
    }

    // --- Ventas: pedidos ---

    /**
     * Consulta el siguiente folio (NO lo incrementa; solo lee FOLIOS_VENTAS).
     * Devuelve data con: sistema, tipoDocto, serie, consecutivo, folio.
     */
    public function folioSiguiente(string $tipoDocto, string $serie): array
    {
        return $this->getData('/api/ventas/folios/siguiente', [
            'tipoDocto' => $tipoDocto,
            'serie' => $serie,
        ]);
    }

    /**
     * Crea y aplica el pedido en Microsip. Devuelve data con:
     * tipoDocumento, documentoId, folio, message.
     */
    public function crearPedido(array $body): array
    {
        return $this->postData('/api/ventas/pedidos', $body);
    }

    /**
     * Aborta un documento de ventas que quedo a medias en la sesion Microsip.
     */
    public function abortarVenta(): array
    {
        return $this->postData('/api/ventas/abortar', []);
    }

    // --- Helpers privados ---

    private function getData(string $path, array $params): array
    {
        return $this->unwrap($this->client()->get($this->baseUrl . $path, $params), $path);
    }

    private function postData(string $path, array $body): array
    {
        return $this->unwrap($this->client()->post($this->baseUrl . $path, $body), $path);
    }

    /**
     * Valida el envoltorio {status, data, error} y devuelve el nodo data.
     */
    private function unwrap(Response $response, string $path): array
    {
        if ($response->failed()) {
            $this->throwAppropriate($response, $path);
        }

        $json = $response->json();
        if (!is_array($json) || !array_key_exists('status', $json)) {
            throw new MicrosipBridgeException(
                "Respuesta invalida del connector en {$path}: falta 'status'",
                ['response_excerpt' => mb_substr((string) $response->body(), 0, 500)],
            );
        }

        if (($json['status'] ?? null) !== 'success') {
            $error = is_array($json['error'] ?? null) ? $json['error'] : [];
            throw new MicrosipBridgeException(
                $error['message'] ?? "El connector respondio error en {$path}",
                ['error' => $error, 'path' => $path],
            );
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : ['value' => $data];
    }

    private function client(): PendingRequest
    {
        return Http::withHeaders([
                'X-Api-Key' => $this->apiKey,
                'Accept' => 'application/json',
            ])
            ->timeout(self::TIMEOUT)
            ->retry(self::RETRY_TIMES, self::RETRY_DELAY_MS, function ($exception) {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response?->status() ?? 0) >= 500);
            }, throw: false);
    }

    private function throwAppropriate(Response $response, string $path): never
    {
        $status = $response->status();
        $bodyTrunc = mb_substr((string) $response->body(), 0, 500);

        Log::error('MicrosipConnectorClient request failed', [
            'path' => $path,
            'status' => $status,
            'body' => $bodyTrunc,
        ]);

        if ($status === 0 || $status >= 500) {
            throw new MicrosipBridgeUnavailableException(
                "Connector Microsip no disponible (status {$status}) en {$path}",
                ['response_excerpt' => $bodyTrunc],
            );
        }

        // 4xx: incluir el motivo real que manda el connector ({error:{...}}).
        $json = $response->json();
        $error = is_array($json['error'] ?? null) ? $json['error'] : [];
        $detalle = $error['message'] ?? $bodyTrunc;
        $codigo = $error['errorCode'] ?? null;

        throw new MicrosipBridgeException(
            "Connector error {$status} en {$path}: {$detalle}" . ($codigo ? " [{$codigo}]" : ''),
            ['error' => $error, 'response_excerpt' => $bodyTrunc, 'path' => $path],
        );
    }
}
