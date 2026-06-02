<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\LoginController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/
Route::post('/login', [LoginController::class, 'login'])->name('login');
Route::get('/', function () {
    return view('Api_Sichat');
});

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

require __DIR__ . '/public-webchat.php';

Route::middleware(['is.auth'])->group(function () {
    Route::post('/destroy/{id_usuario}', [LoginController::class, 'destroy'])->name('destroy');

    Route::post('/send', [MessageController::class, 'sendMessage']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    require __DIR__ . '/Admin/RoutesDashboard.php';
    require __DIR__ . '/Admin/RoutesUser.php';
    require __DIR__ . '/Admin/RoutesContacts.php';
    require __DIR__ . '/Admin/RoutesConversaciones.php';
    require __DIR__ . '/Admin/RoutesGroups.php';
    require __DIR__ . '/Admin/RoutesWhatsapp.php';
    require __DIR__ . '/Admin/RoutesConfiguracion.php';
    require __DIR__ . '/Admin/RoutePlantillas-Campanias.php';
    require __DIR__ . '/Admin/RoutesReportes.php';
    require __DIR__ . '/Admin/RoutesFlowBuilder.php';
    require __DIR__ . '/Admin/RoutesMicrosipDocumentos.php';
    require __DIR__ . '/Admin/RoutesMicrosipArticulos.php';
    require __DIR__ . '/Admin/RoutesMicrosipAutorizadoresAdmin.php';
    require __DIR__ . '/Admin/RoutesSurveyTemplates.php';
});
require __DIR__ . '/Admin/RoutesMicrosip.php';
require __DIR__ . '/Admin/RoutesMicrosipAutorizacionesApi.php';








