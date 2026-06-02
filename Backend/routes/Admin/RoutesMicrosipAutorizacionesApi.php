<?php

use App\Http\Controllers\Admin\MicrosipAuthorizationApiController;
use Illuminate\Support\Facades\Route;

// API para la aplicacion C# de Microsip.
// Autenticacion: header X-SICHAT-API-KEY con el valor de SICHAT_MICROSIP_API_KEY en .env
// microsip.https:api → en produccion rechaza con 403 JSON si no es HTTPS.
Route::middleware(['microsip.https:api', 'microsip.api.key'])->group(function () {

    // Catálogo, asignación y desasignación de equipos (app C#).
    Route::get ('microsip/equipos/catalogo',          [MicrosipAuthorizationApiController::class, 'catalogo']);
    Route::post('microsip/equipos/{id}/asignar',      [MicrosipAuthorizationApiController::class, 'asignar']);
    Route::post('microsip/equipos/{id}/desasignar',   [MicrosipAuthorizationApiController::class, 'desasignar']);

    Route::prefix('microsip/autorizaciones')->group(function () {
        Route::post('/',                 [MicrosipAuthorizationApiController::class, 'store']);
        Route::post('/{uuid}/responder', [MicrosipAuthorizationApiController::class, 'responder']);

        // throttle:60,1 → 60 requests/minuto por IP para el polling.
        Route::get('/{id}', [MicrosipAuthorizationApiController::class, 'show'])
            ->middleware('throttle:60,1');
    });
});
