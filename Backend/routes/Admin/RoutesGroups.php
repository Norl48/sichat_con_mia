<?php

use App\Http\Controllers\GruposController;

Route::get('/grupos', [GruposController::class, 'index']); // Obtener todos los grupos
Route::get('/grupos/{id}', [GruposController::class, 'show']); // Obtener un grupo por ID
Route::post('/grupos', [GruposController::class, 'store']); // Crear un grupo
Route::put('/grupos/{id}', [GruposController::class, 'update']); // Actualizar un grupo
Route::delete('/grupos/{id}', [GruposController::class, 'destroy']); // Eliminar un grupo
Route::get('/grupos/{id}/contactos', [GruposController::class, 'obtenerContactosPorGrupo']); // Obtener contactos asignados a un grupo

