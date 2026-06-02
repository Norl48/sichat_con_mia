<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Helpers\ApiResponse;
use App\Helpers\JwtHandler;

class CheckApiToken
{
    public function handle(Request $request, Closure $next)
    {
        // Obtén el token del header API-KEY
        $header = $request->header('API-KEY');

        // Verifica si el token está presente
        if (!isset($header)) {
            return \App\Http\Helpers\ApiResponse::response('NO AUTH', code: 401);
        }

        // Decodifica el token. decodeToken siempre devuelve un objeto:
        // para token invalido/expirado marca ->invalid / ->expired.
        $jwt = \App\Http\Helpers\JwtHandler::decodeToken($header);
        if (!$jwt || isset($jwt->invalid) || isset($jwt->expired)) {
            return \App\Http\Helpers\ApiResponse::response('NO AUTH', code: 401);
        }
        // Pasa al siguiente middleware o controlador
        return $next($request);
    }
}
