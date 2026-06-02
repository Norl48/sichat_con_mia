<?php

use App\Http\Controllers\MicrosipController;

Route::post('/microsip/almacenes', [MicrosipController::class, 'getAlmacenes']); // Catalogo de almacenes (connector)
Route::post('/microsip/sucursales', [MicrosipController::class, 'getSucursales']); // Catalogo de sucursales (connector)
Route::post('/microsip/vendedores', [MicrosipController::class, 'getVendedores']); // Catalogo de vendedores (connector)
Route::post('/microsip/clientes', [MicrosipController::class, 'getClientes']); // Catalogo de clientes (connector)
Route::post('/microsip/folios_venta', [MicrosipController::class, 'getFoliosVenta']); // Obtener todos los grupos
Route::post('/microsip/folios_venta_mostrador', [MicrosipController::class, 'getFoliosVentaMostrador']); // Obtener todos los grupos
Route::post('/microsip/articulos', [MicrosipController::class, 'getArticulos']); // Obtener todos los grupos
