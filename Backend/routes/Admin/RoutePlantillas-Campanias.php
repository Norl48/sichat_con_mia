<?php
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\PlantillasController;
use App\Http\Controllers\WhatsappTemplateController;

//TEMPLATES
Route::get('/whatsapp-templates', [PlantillasController::class, 'getTemplates']);
Route::get('/whatsapp-templates-load-from-db', [PlantillasController::class, 'fetchTemplates']);
Route::post('/create-template', [PlantillasController::class, 'createTemplates']);
Route::delete('/whatsapp-templates/{id}', [PlantillasController::class, 'deleteTemplate']);
Route::post('/whatsapp-templates/{id}/update', [PlantillasController::class, 'updateTemplate']);



//CAMPAINGS
Route::get('/campaigns', [CampaignController::class, 'index']);
Route::get('/campaigns/{id}', [CampaignController::class, 'show']);
Route::post('/campaigns', [CampaignController::class, 'store']);
Route::put('/campaigns/{id}', [CampaignController::class, 'update']);
Route::delete('/campaigns/{id}', [CampaignController::class, 'destroy']);
Route::post('/campaigns/send', [CampaignController::class, 'send']);

