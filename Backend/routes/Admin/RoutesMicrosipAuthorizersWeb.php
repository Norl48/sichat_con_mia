<?php

use App\Http\Controllers\Admin\MicrosipAuthorizationBitacoraController;
use App\Http\Controllers\Admin\MicrosipAuthorizersController;
use App\Http\Controllers\Admin\MicrosipWebLoginController;
use Illuminate\Support\Facades\Route;

// Autenticacion web para el modulo de autorizaciones Microsip
// microsip.https: redirige a HTTPS en produccion (modo redirect = default)
Route::prefix('microsip')->name('microsip.')->middleware('microsip.https')->group(function () {

    Route::get('/login', [MicrosipWebLoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [MicrosipWebLoginController::class, 'login'])->name('login.post');
    Route::post('/logout', [MicrosipWebLoginController::class, 'logout'])->name('logout');

    // Rutas protegidas
    Route::middleware('microsip.web.auth')->group(function () {

        // Usuarios autorizadores
        Route::prefix('authorizers')->name('authorizers.')->group(function () {
            Route::get('/',              [MicrosipAuthorizersController::class, 'index'])->name('index');
            Route::get('/create',        [MicrosipAuthorizersController::class, 'create'])->name('create');
            Route::post('/',             [MicrosipAuthorizersController::class, 'store'])->name('store');
            Route::get('/{authorizer}',  [MicrosipAuthorizersController::class, 'edit'])->name('edit');
            Route::put('/{authorizer}',  [MicrosipAuthorizersController::class, 'update'])->name('update');
            Route::patch('/{authorizer}/toggle', [MicrosipAuthorizersController::class, 'toggleActivo'])->name('toggle');
            Route::delete('/{authorizer}',       [MicrosipAuthorizersController::class, 'destroy'])->name('destroy');
        });

        // Bitacora de autorizaciones (solo lectura)
        Route::prefix('authorizations')->name('authorizations.')->group(function () {
            Route::get('/',                [MicrosipAuthorizationBitacoraController::class, 'index'])->name('index');
            Route::get('/{authorization}', [MicrosipAuthorizationBitacoraController::class, 'show'])->name('show');
        });
    });
});
