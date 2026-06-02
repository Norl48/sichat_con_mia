<?php
namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;

class LoginController extends Controller
{
    public function login(Request $request)
    {
        try {
            $errorLicencia = self::verificarUsuariosDisponibles();

            if ($errorLicencia) {
                return ApiResponse::response('error', $errorLicencia, [], 400);
            }

            $json = json_decode($request->getContent());


            if (empty($json))
                return ApiResponse::response('Invalid json', code: 400);

            //validamos que el json contenga los campos necesarios
            $validator = Validator::make((array) $json, [
                'email' => 'required|string|nullable',
                'pass' => 'required|string|nullable',
            ]);
            if ($validator->fails())
                return ApiResponse::response('Fallo', 'Error en los datos proporcionados', $validator->errors(), 400);

            $user = User::query()
                ->where('email', $json->email)
                ->orWhere('name', $json->email)
                ->first();

            if (!isset($user))
                return ApiResponse::response('ERROR', 'No se encontro el usuario', code: 400);

            if (!password_verify($json->pass, $user->password))
                return ApiResponse::response('ERROR', 'Error en los datos proporcionados', code: 400);

            $token = JwtHandler::createTokenUser($user);

            return ApiResponse::response('Success', 'OK', [
                'token' => $token,
                'user' => $user->name,
                'id' => $user->id,
                'nombre_completo' => $user->nombre_completo,
                'rol' => $user->rol,
                "permiso" => $user->permiso
            ], 200);
        } catch (\Exception $e) {
            \Log::debug($e->getMessage());
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }

    }


    public function verificarUsuariosDisponibles(): string
    {
        try {
            // Sesiones activas actuales (usuarios con remember_token)
            $sesionesActivas = User::whereNotNull('remember_token')->count();

            // El endpoint exige en_uso >= 1. Además conviene incluir el login en curso.
            // Si no hay nadie, será 1; si hay N, enviamos N+1 para validar cupo.
            $enUso = max(1, $sesionesActivas + 1);

            $url = env('LICENCIAS_VERIFY_URL', 'https://licenciasng.com.mx/public/api/licencias/verify');
            $licencia = env('licencia');        // cadena larga cifrada
            $claveProducto = env('clave_producto');  // p. ej. sibot_admin_seg_doctos
            $hardwareId = env('hardware_id');     // GUID del servidor/equipo
            if(!$licencia || !$claveProducto ||  $hardwareId){
                return '';
            }
            $payload = [
                'licencia' => $licencia,
                'clave_producto' => $claveProducto,
                'hardware_id' => $hardwareId,
                'en_uso' => $enUso,
            ];

            $resp = Http::timeout(10)
                ->acceptJson()
                ->asJson()
                ->post($url, $payload);

            if (!$resp->successful()) {
                \Log::warning('LicenciasVerify: HTTP no exitoso', [
                    'status' => $resp->status(),
                    'body' => json_decode($resp->body())->message,
                    'payload' => $payload,
                ]);
                return json_decode($resp->body())->message;
            }

            $json = $resp->json();

            // Estructura esperada:
            // {
            //   "response": {
            //      "estatus":"OK",
            //      "clave_producto":"...", "hardware_id":"...", "caducidad":"...",
            //      "usuarios":N, "es_multi_usuario":"S|N"
            //   },
            //   "signature":"<firma>"
            // }

            $res = data_get($json, 'response');
            $estatus = data_get($res, 'estatus');

            if ($estatus !== 'OK') {
                \Log::info('LicenciasVerify: estatus distinto de OK', ['response' => $res]);
                return 'Ocurrio un problema al verificar la licencia';
            }

            return '';

        } catch (\Throwable $e) {
            \Log::error('LicenciasVerify error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return 'Ocurrio un problema al verificar la licencia';
        }
    }


    public function destroy($id_usuario)
    {
        try {
            User::where('id', $id_usuario)->update(['remember_token' => null]);
        } catch (\Exception $e) {
            return ApiResponse::response(status: 'error', message: 'Message: ' . $e->getMessage() . '<br />Controller: ' . get_class($this), code: 500);
        }
    }
}
