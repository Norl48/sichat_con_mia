<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupContact;
use Illuminate\Http\Request;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Services\Microsip\Connector\MicrosipConnectorClient;
use App\Services\Microsip\Exceptions\MicrosipBridgeException;
use App\Services\Microsip\Exceptions\MicrosipBridgeUnavailableException;
use App\Services\Microsip\Search\ArticuloSearch;

class MicrosipController extends Controller
{
    /**
     * Catalogos para los selectores del FlowBuilder. Se sirven via el connector
     * (Configuracion > API de Microsip) y se devuelven bajo 'data' para que
     * MicrosipResourceSelect los lea como data.dataset.data.
     */
    public function getAlmacenes()
    {
        return $this->catalog(fn (MicrosipConnectorClient $c) => $c->almacenes(pageSize: 200), 'almacenes');
    }

    public function getSucursales()
    {
        return $this->catalog(fn (MicrosipConnectorClient $c) => $c->sucursales(pageSize: 200), 'sucursales');
    }

    public function getVendedores()
    {
        return $this->catalog(fn (MicrosipConnectorClient $c) => $c->vendedores(pageSize: 200), 'vendedores');
    }

    public function getClientes(Request $request)
    {
        $clave = $request->input('clave');
        $telefono = $request->input('telefono');
        $pageSize = (int) $request->input('pageSize', 200);

        return $this->catalog(
            fn (MicrosipConnectorClient $c) => $c->clientes($clave, $telefono, 1, $pageSize),
            'clientes',
        );
    }

    private function catalog(\Closure $call, string $recurso)
    {
        try {
            $data = $call(app(MicrosipConnectorClient::class));

            return ApiResponse::response('success', ucfirst($recurso) . ' obtenidos exitosamente', [
                'data' => $data['items'] ?? [],
            ], 200);
        } catch (\Throwable $e) {
            Log::error("Error al obtener {$recurso} de microsip: " . $e->getMessage());

            return ApiResponse::response('error', $e->getMessage(), [], 502);
        }
    }
    public function getFoliosVenta()
    {
        try {
            $response = Http::withHeaders([])->get(env("URL_MICROSIP") . "/folios_venta");

            if ($response->successful()) {

                return ApiResponse::response('success', 'Folios obtenidos exitosamente', $response->json('dataset'), 200);

            }

            if ($response->clientError()) {
                Log::warning("Error de cliente al obtener los folios: " . $response->body());
                return ApiResponse::response('error', 'Error al obtener folios venta (Cliente): ' . $response->body(), [], $response->status());
            }

            // Manejo de errores del servidor (5XX)
            if ($response->serverError()) {
                Log::error("Error del servidor al obtener folios venta: " . $response->body());
                return ApiResponse::response('error', 'Error del servidor al obtener folios venta: ' . $response->body(), [], $response->status());
            }
            return ApiResponse::response('success', 'Grupos obtenidos exitosamente', [], 200);
        } catch (\Exception $e) {
            Log::error("Error in sendMessage: " . $e->getMessage());
            return ApiResponse::response('error', 'Ocurrio un error al obtener los folios venta de microsip', $e->getMessage(), 500);
        }

    }
    public function getFoliosVentaMostrador()
    {
        try {
            $response = Http::withHeaders([])->get(env("URL_MICROSIP") . "/folios_venta_mostrador");

            if ($response->successful()) {

                return ApiResponse::response('success', 'Folios obtenidos exitosamente', $response->json('dataset'), 200);

            }

            if ($response->clientError()) {
                Log::warning("Error de cliente al obtener los folios venta mostrador: " . $response->body());
                return ApiResponse::response('error', 'Error al obtener folios venta mostrador (Cliente): ' . $response->body(), [], $response->status());
            }

            // Manejo de errores del servidor (5XX)
            if ($response->serverError()) {
                Log::error("Error del servidor al obtener folios venta mostrador : " . $response->body());
                return ApiResponse::response('error', 'Error del servidor al obtener folios venta mostrador : ' . $response->body(), [], $response->status());
            }
            return ApiResponse::response('success', 'Grupos obtenidos exitosamente', [], 200);
        } catch (\Exception $e) {
            Log::error("Error in sendMessage: " . $e->getMessage());
            return ApiResponse::response('error', 'Ocurrio un error al obtener los folios venta mostrador  de microsip', $e->getMessage(), 500);
        }

    }
    /**
     * Busqueda de articulos para el panel del chat (Componente Articulos.vue).
     * Va por el connector (X-Api-Key, /api/catalog/articulos) igual que el
     * resto; el endpoint legacy directo a URL_MICROSIP/articulos ya no existe.
     *
     * El front manda { buscar, buscarPor: Nombre|Clave, almacen_id } y espera
     * el shape legacy en MAYUSCULAS (CLAVE_ARTICULO, NOMBRE, PRECIO_IMPUESTO,
     * EXISTENCIAS), que tambien consume WhatsappController::sendArticulos.
     */
    public function getArticulos(Request $request)
    {
        try {
            $validated = $request->validate([
                'buscar' => 'nullable|string',
                'buscarPor' => 'nullable|string',
                'almacen_id' => 'nullable',
            ]);

            $termino = trim((string) ($validated['buscar'] ?? ''));
            if ($termino === '') {
                return ApiResponse::response('success', 'Sin termino de busqueda', [], 200);
            }

            $porNombre = strtolower((string) ($validated['buscarPor'] ?? 'Nombre')) === 'nombre';

            // Defaults globales (Configuracion > API Microsip): cliente para
            // precios + almacen/sucursal. El almacen del front tiene prioridad.
            $clienteId = config('microsip.catalogo.cliente_id');
            $sucursalId = config('microsip.catalogo.sucursal_id');
            $almacenId = is_numeric($validated['almacen_id'] ?? null)
                ? (int) $validated['almacen_id']
                : (is_numeric(config('microsip.catalogo.almacen_id')) ? (int) config('microsip.catalogo.almacen_id') : null);

            $base = array_filter([
                'campoBusqueda' => $porNombre ? 'NOMBRE' : 'CLAVE',
                'page' => 1,
                'pageSize' => 20,
                'clienteId' => is_numeric($clienteId) ? (int) $clienteId : null,
                'sucursalId' => is_numeric($sucursalId) ? (int) $sucursalId : null,
                'almacenId' => $almacenId,
                'soloConPrecio' => is_numeric($clienteId),
                'incluirExistencia' => true,
                'fecha' => now()->toDateString(),
            ], static fn ($v) => $v !== null);

            $connector = app(MicrosipConnectorClient::class);
            $items = [];

            if ($porNombre) {
                // Multi-palabra: tokeniza (AND) con red de seguridad; ignora
                // las clausulas CLAVE (aqui se busca explicitamente por nombre).
                foreach (ArticuloSearch::clauses($termino) as $clause) {
                    if (($clause['campoBusqueda'] ?? null) === 'CLAVE') {
                        continue;
                    }
                    $items = $connector->buscarArticulos(array_merge($base, $clause))['items'] ?? [];
                    if ($items !== []) {
                        break;
                    }
                }
            } else {
                $items = $connector->buscarArticulos(array_merge($base, ['search' => $termino]))['items'] ?? [];
            }

            $mapped = array_map(static fn ($a) => [
                'ARTICULO_ID' => $a['articuloId'] ?? $a['id'] ?? null,
                'CLAVE_ARTICULO' => $a['clave'] ?? null,
                'NOMBRE' => $a['nombre'] ?? null,
                'PRECIO_IMPUESTO' => $a['precioConImpuestos'] ?? $a['precio'] ?? 0,
                'EXISTENCIAS' => $a['existencia'] ?? 0,
            ], $items);

            return ApiResponse::response('success', 'Articulos obtenidos exitosamente', $mapped, 200);
        } catch (MicrosipBridgeException | MicrosipBridgeUnavailableException $e) {
            Log::warning('getArticulos connector: ' . $e->getMessage());
            return ApiResponse::response('error', 'No se pudo consultar Microsip: ' . $e->getMessage(), [], 502);
        } catch (\Throwable $e) {
            Log::error('getArticulos: ' . $e->getMessage());
            return ApiResponse::response('error', 'Error al obtener los articulos de Microsip', [], 500);
        }
    }
}


