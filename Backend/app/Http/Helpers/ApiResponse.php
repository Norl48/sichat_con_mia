<?php

namespace App\Http\Helpers;

use Illuminate\Http\JsonResponse;

/*
 * Clase helper para el response de la api, todos los controladores deben implementarlo
 */
class ApiResponse
{
    public static function response(string $status = 'success', string $message = 'OK', $data = [], int $code = 200): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'message' => $message,
            'dataset' => $data
        ], $code);
    }
}
