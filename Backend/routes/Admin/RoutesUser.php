<?php

use App\Http\Middleware\HasRight;
use Illuminate\Support\Facades\Route;
use App\Http\Helpers\PermissionHelper;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ConsultoresController;

Route::get('/consultores', [UserController::class, 'getConsultores']);

Route::get('/administradores', [UserController::class, 'getAdministradores']);

Route::get('/getByConsul/configuracion/{id}', [UserController::class, 'getByConsul']);

Route::post('/editarUsuario/configuracion/{id}', [UserController::class, 'editarUsuario']);

Route::post('/usuarios', [UserController::class, 'post']);

Route::put('/usuarios', [UserController::class, 'put']);

Route::delete('/usuarios/{id_usuario}', [UserController::class, 'delete']);
//FUNCIONES CONSULTORES

Route::post('/consultores/contactos', [ConsultoresController::class, 'obtenerContactosAsignados']);

Route::post('/reasignarConsultor', [ConsultoresController::class, 'reasignar']);

Route::post('/actualizar-ultima', [ConsultoresController::class, 'actualizarUltimaConexion']);

Route::post('/toggleStatusUser', [UserController::class, 'toggleStatusUser']);













