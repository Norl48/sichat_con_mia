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

class ArticulosController extends Controller
{
    public function get(Request $request)
    {
        try {
            // Recibe el almacen_id
            $validator = Validator::make($request->all(), [
                'almacen_id' => 'required|int',
                'nombre' => 'required|int'
            ]);
            $data = \DB::select('select * from obtener_articulos_con_clave(?)', [19]);
            $data = Utils::sanitize($data);

            return ApiResponse::response('Success', 'OK', $data);
        } catch (\Exception $e) {
            Log::error('Login error: ' . $e->getMessage());
            return ApiResponse::response('ERROR', $e->getMessage(), [], 400);
        }
    }


    public function buscarArticulos(Request $request)
    {

        try {
            $data = [];
            if ($request->buscar) {
                if ($request->buscarPor == 'Clave') {
                    $data = \DB::select("SELECT b.* from  obtener_articulos_con_clave(?) b where  b.clave_articulo = ?
                    ", [$request->almacen_id, $request->buscar]);

                } elseif ($request->buscarPor == 'Nombre') {

                    $data = \DB::select("SELECT b.* from  obtener_articulos_con_clave( ? ) b where upper(b.nombre) containing upper(?)
                    ", [$request->almacen_id, $request->buscar]);
                }
            } else {
                $data = \DB::select("select * from obtener_articulos_con_clave( ? )", [$request->almacen_id]);
            }

            \Log::debug(json_encode($data));
            return ApiResponse::response(data: Utils::sanitize($data));
        } catch (\Exception $e) {
            \Log::debug($e->getMessage());
            return ApiResponse::Response(message: $e->getMessage(), code: 500);
        }
    }
    public function getPrecios($id)
    {

        try {
            $precios = \DB::select("SELECT a.precio,b.nombre
            from precios_articulos a
            join precios_empresa b on b.precio_empresa_id = a.precio_empresa_id
            where articulo_id = ?", [$id]);
            return ApiResponse::response(data: Utils::sanitize($precios));
        } catch (\Exception $e) {
            return ApiResponse::Response(message: $e->getMessage(), code: 500);
        }
    }
}
