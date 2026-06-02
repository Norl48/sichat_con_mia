<?php


use App\Http\Controllers\DashboardController;

Route::get('/campaigns-data', [DashboardController::class, 'campaignsData']);
Route::get('/campaigns-last', [DashboardController::class, 'lastCampaignData']);
Route::get('/contacts-data', [DashboardController::class, 'contactsData']);
Route::get('/cantidad-conversaciones', [DashboardController::class, 'cantidadConversacionesPorConsultorMesActual']);
Route::get('/duracion-conversaciones', [DashboardController::class, 'duracionPromedioConversacionesConsultores']);

Route::get('/consultores-activos', [DashboardController::class, 'getConsultoresActivos']);
Route::get('/consultores-conexion', [DashboardController::class, 'getConsultoresConexion']);




Route::get('/getConsultorData/{id}', [DashboardController::class, 'getConsultorData']);

