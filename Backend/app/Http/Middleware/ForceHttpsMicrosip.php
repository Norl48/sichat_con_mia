<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fuerza HTTPS en producción para las rutas del módulo Microsip Autorizaciones.
 *
 * Parámetro de ruta `mode`:
 *   - 'redirect' (default): redirige a la misma URL en HTTPS (rutas web Blade).
 *   - 'api': devuelve 403 JSON (rutas API consumidas por la app C#).
 *
 * En entornos no-production el middleware es transparente, permitiendo desarrollo
 * local sin certificado y staging con su propia política de TLS.
 *
 * Uso en rutas:
 *   ->middleware('microsip.https')          // web, redirect
 *   ->middleware('microsip.https:api')      // API, JSON 403
 */
class ForceHttpsMicrosip
{
    public function handle(Request $request, Closure $next, string $mode = 'redirect'): Response
    {
        if (app()->environment('production') && !$request->secure()) {
            if ($mode === 'api') {
                return response()->json([
                    'success' => false,
                    'message' => 'Este endpoint requiere HTTPS. Conexión rechazada.',
                ], 403);
            }

            return redirect()->secure($request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
