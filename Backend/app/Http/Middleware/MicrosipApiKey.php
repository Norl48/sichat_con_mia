<?php
declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MicrosipApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('microsip.autorizaciones_api_key');

        if (empty($expected)) {
            return response()->json([
                'success' => false,
                'message' => 'API key no configurada en el servidor.',
            ], 500);
        }

        $provided = $request->header('X-SICHAT-API-KEY');

        if ($provided !== $expected) {
            return response()->json([
                'success' => false,
                'message' => 'API key invalida.',
            ], 401);
        }

        return $next($request);
    }
}
