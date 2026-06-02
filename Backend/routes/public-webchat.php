<?php

use App\Http\Controllers\PublicApi\WebChatController;
use Illuminate\Support\Facades\Route;

Route::middleware(['webchat.cors'])->prefix('webchat')->group(function () {
    Route::options('/{any?}', fn () => response('', 204))->where('any', '.*');
    Route::get('/config/{slug}', [WebChatController::class, 'config'])
        ->where('slug', '[a-z0-9\-]+');
    Route::post('/init', [WebChatController::class, 'init']);
    Route::post('/message', [WebChatController::class, 'message']);
    Route::get('/history/{visitor_uuid}', [WebChatController::class, 'history'])
        ->where('visitor_uuid', '[0-9a-fA-F\-]{36}');
    Route::post('/pusher/auth', [WebChatController::class, 'pusherAuth']);
});
