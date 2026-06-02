<?php

namespace App\Http\Middleware;

use Closure;
use stdClass;
use App\Models\User;
use Illuminate\Http\Request;
use App\Http\Helpers\JwtHandler;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IsAuth
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header('API-KEY');

        if (!isset($header)) // Revisar que el encabezado contiene información
            return ApiResponse::response('Error', 'NO API KEY', code: 401);

        $jwt = JwtHandler::decodeToken($header); // Decodificar el token

        if (isset($jwt->invalid)) // Validación del token
            return ApiResponse::response('Error','Token invalido', code: 401);

        if (isset($jwt->expired)) // Comprobar la expiración
            return ApiResponse::response('Error','La sesión ha expirado', code: 401);

        $jwt->token = $header;

        if (!isset($jwt->exp) || $jwt->exp <= time()) // Comprobar expiración
            return ApiResponse::response('Error','Token invalido o expirado', code: 401);

        // Validar el usuario y token en la base de datos
        $user = User::query()->where('id', $jwt->id)->where('remember_token', $header)->first();



        if (!$user){ return ApiResponse::response('Error','Cierre sesión y vuelva a iniciar', code: 400);}


        // Autenticar el usuario en el contexto global de Laravel
        Auth::loginUsingId($user->id);

        return $next($request);
    }
}
