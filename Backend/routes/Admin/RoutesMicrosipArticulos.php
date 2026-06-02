<?php

use App\Http\Controllers\Admin\MicrosipArticulosController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/microsip-articulos')->group(function () {
    Route::post('/buscar', [MicrosipArticulosController::class, 'buscar']);
    Route::get('/asignadas', [MicrosipArticulosController::class, 'asignadas']);
    Route::post('/actualizar-nombres', [MicrosipArticulosController::class, 'actualizarNombres']);
    Route::post('/imagen', [MicrosipArticulosController::class, 'subirImagen']);
    Route::post('/imagen-web', [MicrosipArticulosController::class, 'buscarImagenesWeb']);
    Route::post('/imagen-url', [MicrosipArticulosController::class, 'asignarDesdeUrl']);
    Route::delete('/imagen', [MicrosipArticulosController::class, 'eliminarImagen']);
});
