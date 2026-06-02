<?php

use App\Http\Controllers\Admin\FlowBuilderController;
use App\Http\Controllers\Admin\WebChatConfigController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/flow-builder')->group(function () {
    Route::get('/node-types', [FlowBuilderController::class, 'nodeTypes']);
    Route::get('/purposes', [FlowBuilderController::class, 'purposes']);
    Route::post('/ai/generate', [FlowBuilderController::class, 'aiGenerate']);
    Route::get('/flows', [FlowBuilderController::class, 'index']);
    Route::post('/flows', [FlowBuilderController::class, 'store']);
    Route::get('/flows/{flow}', [FlowBuilderController::class, 'show']);
    Route::put('/flows/{flow}', [FlowBuilderController::class, 'update']);
    Route::delete('/flows/{flow}', [FlowBuilderController::class, 'destroy']);
    Route::patch('/flows/{flow}/toggle-active', [FlowBuilderController::class, 'toggleActive']);
    Route::post('/flows/{flow}/ai/iterate', [FlowBuilderController::class, 'aiIterate']);
    Route::post('/flows/{flow}/simulation/start', [FlowBuilderController::class, 'simulationStart']);
    Route::post('/simulation/step', [FlowBuilderController::class, 'simulationStep']);
    Route::post('/simulation/reset', [FlowBuilderController::class, 'simulationReset']);
    Route::get('/flows/{flow}/triggers', [FlowBuilderController::class, 'triggersIndex']);
    Route::post('/flows/{flow}/triggers', [FlowBuilderController::class, 'triggersStore']);
    Route::put('/triggers/{trigger}', [FlowBuilderController::class, 'triggersUpdate']);
    Route::delete('/triggers/{trigger}', [FlowBuilderController::class, 'triggersDestroy']);
});

Route::get('/admin/webchat-config', [WebChatConfigController::class, 'show']);
Route::put('/admin/webchat-config', [WebChatConfigController::class, 'update']);
