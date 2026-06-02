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


    public static function errorResponse($e, $class, $code = 500): JsonResponse
    {
        return response()->json([
            'status' => 'bad_request',
            'message' => 'Message: ' . $e . '<br><br>Controller: ' . get_class($class)
        ], $code);
    }
}
