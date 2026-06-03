<?php
use App\Http\Controllers\Admin\AiSettingsController;
use App\Http\Controllers\Admin\BotPhoneNumberController;
use App\Http\Controllers\ConfiguracionController;


Route::get('/configuracion', [ConfiguracionController::class, 'get']);
Route::post('/configuracion/savePusher', [ConfiguracionController::class, 'savePusher']);
Route::post('/configuracion/saveSchedules', [ConfiguracionController::class, 'saveSchedules']);
Route::post('/configuracion/saveDefaultMessages', [ConfiguracionController::class, 'saveDefaultMessages']);
Route::post('/configuracion/saveSurveySettings', [ConfiguracionController::class, 'saveSurveySettings']);
Route::post('/configuracion/saveApiMicrosipSettings', [ConfiguracionController::class, 'saveApiMicrosipSettings']);
Route::post('/configuracion/saveConfigMicrosip', [ConfiguracionController::class, 'saveConfigMicrosip']);
Route::post('/configuracion/saveMercadoPago', [ConfiguracionController::class, 'saveMercadoPagoSettings']);
Route::post('/configuracion/saveLicenciaConfiguracion', [ConfiguracionController::class, 'saveLicenciaConfiguracion']);

Route::prefix('admin')->group(function () {
    Route::get('/ai-settings', [AiSettingsController::class, 'show']);
    Route::put('/ai-settings', [AiSettingsController::class, 'update']);
    Route::post('/ai-settings/test', [AiSettingsController::class, 'test']);

    Route::get('/ai-settings/openai', [AiSettingsController::class, 'showOpenAi']);
    Route::put('/ai-settings/openai', [AiSettingsController::class, 'updateOpenAi']);
    Route::post('/ai-settings/openai/test', [AiSettingsController::class, 'testOpenAi']);

    Route::get('/bot-phone-numbers', [BotPhoneNumberController::class, 'index']);
    Route::post('/bot-phone-numbers', [BotPhoneNumberController::class, 'store']);
    Route::put('/bot-phone-numbers/{botPhoneNumber}', [BotPhoneNumberController::class, 'update']);
    Route::delete('/bot-phone-numbers/{botPhoneNumber}', [BotPhoneNumberController::class, 'destroy']);
    Route::post('/bot-phone-numbers/{botPhoneNumber}/test', [BotPhoneNumberController::class, 'test']);
});
