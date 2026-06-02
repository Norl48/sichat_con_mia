<?php

use App\Http\Controllers\ReportesController;

Route::post('/exportar/conversaciones/{formato}', [ReportesController::class, 'exportarConversaciones']);
Route::post('/exportar/encuestas/{formato}', [ReportesController::class, 'exportarEncuestas']);
Route::post('campaigns/report/{campaign}/{format}', [ReportesController::class, 'reportCampaing']);


