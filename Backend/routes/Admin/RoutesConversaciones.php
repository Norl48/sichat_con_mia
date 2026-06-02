<?php

use App\Http\Controllers\ConversacionesController;

Route::post('/conversaciones/iniciar', [ConversacionesController::class, 'iniciarConversacion']);
Route::post('/conversaciones/terminar', [ConversacionesController::class, 'terminarConversacion']);
Route::post('/conversaciones/mensajes-activos', [ConversacionesController::class, 'obtenerMensajesDeConversacionActiva']);
Route::get('/conversaciones/terminar-todas', [ConversacionesController::class, 'desasignarTodasConversaciones']);


