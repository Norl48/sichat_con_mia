<?php

namespace App\Http\Controllers;

use App\Http\Helpers\Utils;
use App\Models\Empresa;
use App\Models\User;
use App\Models\Usuarios_empresa;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Config;
class MicrosipController extends Controller
{
    public function getAlmacenes(Request $request)
    {
        try {
            $data = \DB::select('select a.almacen_id,a.nombre from almacenes a');
            // \Log::debug(json_encode($data));
            // $data = Utils::sanitize($data);

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }
    public function getFolios_venta(Request $request)
    {
        try {
            $data = \DB::select("select serie from folios_ventas where tipo_docto = 'F'");
            // $data = Utils::sanitize($data);

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }

    public function getFolios_venta_mostrador(Request $request)
    {
        try {
            $data = \DB::select("select a.serie, a.consecutivo, a.caja_id
                from folios_cajas a
                join cajas b on(b.caja_id = a.caja_id)
                where a.tipo_docto = 'V'");
            // $data = Utils::sanitize($data);

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }

    public function getSucursales(Request $request)
    {
        try {
            $data = \DB::select("SELECT SUCURSAL_ID, NOMBRE FROM SUCURSALES");

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }
    public function getClientes(Request $request)
    {
        try {
            $data = \DB::select("select CLIENTE_ID, NOMBRE from clientes c");

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }
    public function verificarClave(Request $request)
    {
        $password = $request->input('CLAVE_ACCESO');
        $usuario = \DB::selectOne("select * from ng_configuracion_pedidos where clave = 'USUARIO'");

        $connectionConfig = Config::get('database.connections.firebird');
        $connectionConfig['password'] = $password;
        $connectionConfig['username'] = strtoupper($usuario->VALOR);

        Config::set('database.connections.firebird_temp', $connectionConfig);

        try {
            $conexion = \DB::connection('firebird_temp');

            $dato = $conexion->table('DOCTOS_VE')->first();

            return ApiResponse::response('Success', 'Clave comprobada correctamente');
        } catch (\Exception $e) {
            \Log::debug(json_encode($e->getMessage()));
            return ApiResponse::response('Error', 'Clave incorrecta,', [], 400);
        }
    }
}
