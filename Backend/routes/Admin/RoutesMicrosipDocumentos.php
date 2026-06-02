<?php

use App\Http\Controllers\Admin\MicrosipDocumentosController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/microsip-documentos')->group(function () {
    Route::get('/', [MicrosipDocumentosController::class, 'index']);
    Route::get('/{id}', [MicrosipDocumentosController::class, 'show']);
    Route::post('/{id}/retry', [MicrosipDocumentosController::class, 'retry']);
    Route::delete('/{id}', [MicrosipDocumentosController::class, 'destroy']);
});
