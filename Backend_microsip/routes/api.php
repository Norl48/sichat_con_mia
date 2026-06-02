<?php

use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\MicrosipController;
use App\Http\Controllers\PedidosController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\VendedorController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\VentaMostradorController;
use Illuminate\Http\Request;
use App\Http\Middleware\IsAuth;
use App\Http\Helpers\ApiResponse;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\ArticulosController;
use App\Http\Controllers\ClientesController;
use App\Http\Controllers\BotCatalogoController;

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
Route::post('/auth', fn() => ApiResponse::response())->middleware([IsAuth::class]);

Route::post('/login', [LoginController::class, 'login']);

Route::get('/articulos', [ArticulosController::class, 'buscarArticulos']);

Route::get('/almacenes', [MicrosipController::class, 'getAlmacenes']);

Route::get('/folios_venta', [MicrosipController::class, 'getFolios_venta']);

Route::get('/folios_venta_mostrador', [MicrosipController::class, 'getFolios_venta_mostrador']);

Route::get('/sucursales', [MicrosipController::class, 'getSucursales']);

Route::get('/clientes', [MicrosipController::class, 'getClientes']);

Route::post('/ventas', [VentaController::class, 'post']);

Route::post('/venta_mostrador', [VentaMostradorController::class, 'post']);

Route::middleware(['checkApiToken'])->group(function () {
});

// Endpoints read-only que alimentan al FlowMaker/bot del lado Sichat.
// Auth: checkApiToken (comunicacion backend-a-backend, exige API-KEY valida).
Route::middleware(['checkApiToken'])->prefix('bot')->group(function () {
    Route::get('/grupos_lineas', [BotCatalogoController::class, 'gruposLineas']);
    Route::get('/lineas_articulos', [BotCatalogoController::class, 'lineasArticulos']);
    Route::get('/articulos_sync', [BotCatalogoController::class, 'articulosSync']);
    Route::get('/claves_articulos', [BotCatalogoController::class, 'clavesArticulos']);
    Route::get('/precios_empresa', [BotCatalogoController::class, 'preciosEmpresa']);
    Route::get('/precio_articulo_cliente', [BotCatalogoController::class, 'precioArticuloCliente']);
    Route::get('/precio_con_impuestos', [BotCatalogoController::class, 'precioConImpuestos']);
    Route::get('/precio_lista', [BotCatalogoController::class, 'precioLista']);
    Route::get('/clientes/buscar', [BotCatalogoController::class, 'clientesBuscar']);
});

Route::get('/', function (Request $request) {
    return 'API SICHAT MICROSIP';
});
