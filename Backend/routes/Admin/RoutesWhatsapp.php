<?php

use App\Http\Controllers\WhatsappController;
use App\Http\Controllers\CartOrderController;

Route::post('/send-message', [WhatsappController::class, 'sendMessage']);
Route::post('/send-location', [WhatsappController::class, 'sendLocation']);
Route::post('/send-audio', [WhatsappController::class, 'sendAudio']);
Route::post('/send-compressed-file', [WhatsappController::class, 'sendCompressedFile']);
Route::post('/send-imagen', [WhatsappController::class, 'sendImage']);
Route::post('/send-document', [WhatsappController::class, 'sendDocument']);
Route::post('/send-template-message', [WhatsappController::class, 'sendTemplateMessage']);
Route::post('/sendTemplateToContact', [WhatsappController::class, 'sendTemplateMessageToContact']);
Route::post('/send-video', [WhatsappController::class, 'sendVideo']);
Route::post('/send-articulos', [WhatsappController::class, 'sendArticulos']);
Route::post('/cart-orders/enviar', [CartOrderController::class, 'enviar']);
