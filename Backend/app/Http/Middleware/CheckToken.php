<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CheckToken
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        // Comprueba si el token está presente en las cabeceras
        if (!$request->bearerToken()) {
            // Retorna un error JSON si no hay token
            return response()->json(['message' => 'No está autorizado'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        // Continúa con la solicitud si el token está presente
        return $next($request);
    }
}

