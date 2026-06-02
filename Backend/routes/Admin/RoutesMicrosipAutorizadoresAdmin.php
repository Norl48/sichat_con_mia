<?php

use App\Http\Controllers\Admin\MicrosipAutorizadoresAdminController;
use App\Http\Controllers\Admin\MicrosipBitacoraAdminController;
use App\Http\Controllers\Admin\MicrosipEquiposAdminController;
use App\Http\Controllers\Admin\MicrosipGruposAdminController;
use Illuminate\Support\Facades\Route;

// Rutas del panel Vue para administrar autorizadores Microsip.
// Protegidas por is.auth (JWT del admin Vue), no por API Key.
Route::prefix('admin/microsip-autorizadores')->group(function () {
    Route::get('/',              [MicrosipAutorizadoresAdminController::class, 'index']);
    Route::post('/',             [MicrosipAutorizadoresAdminController::class, 'store']);
    Route::put('/{id}',          [MicrosipAutorizadoresAdminController::class, 'update']);
    Route::delete('/{id}',       [MicrosipAutorizadoresAdminController::class, 'destroy']);
    Route::patch('/{id}/toggle', [MicrosipAutorizadoresAdminController::class, 'toggle']);
});

Route::get('admin/microsip-bot-phones', [MicrosipAutorizadoresAdminController::class, 'botPhones']);

Route::prefix('admin/microsip-grupos')->group(function () {
    Route::get('/',                             [MicrosipGruposAdminController::class, 'index']);
    Route::get('/autorizadores-disponibles',    [MicrosipGruposAdminController::class, 'autorizadoresDisponibles']);
    Route::post('/',                            [MicrosipGruposAdminController::class, 'store']);
    Route::put('/{id}',                         [MicrosipGruposAdminController::class, 'update']);
    Route::delete('/{id}',                      [MicrosipGruposAdminController::class, 'destroy']);
    Route::patch('/{id}/toggle',                [MicrosipGruposAdminController::class, 'toggle']);
});

Route::prefix('admin/microsip-equipos')->group(function () {
    Route::get('/',                    [MicrosipEquiposAdminController::class, 'index']);
    Route::post('/',                   [MicrosipEquiposAdminController::class, 'store']);
    Route::put('/{id}',                [MicrosipEquiposAdminController::class, 'update']);
    Route::delete('/{id}',             [MicrosipEquiposAdminController::class, 'destroy']);
    Route::patch('/{id}/toggle',       [MicrosipEquiposAdminController::class, 'toggle']);
    Route::patch('/{id}/desasignar',   [MicrosipEquiposAdminController::class, 'desasignar']);
});

Route::prefix('admin/microsip-bitacora')->group(function () {
    Route::get('/',    [MicrosipBitacoraAdminController::class, 'index']);
    Route::get('/{id}', [MicrosipBitacoraAdminController::class, 'show']);
});
