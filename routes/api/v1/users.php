<?php

use App\Http\Controllers\Api\V1\AiAssistant\AiAssistantController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')
    ->prefix('ai-assistant')
    ->group(function () {
        Route::post('/chat', [
            AiAssistantController::class,
            'chat',
        ])->middleware('throttle:15,1');

        Route::get('/sessions', [
            AiAssistantController::class,
            'sessions',
        ]);

        Route::delete('/history/{sessionId}', [
            AiAssistantController::class,
            'destroy',
        ])->whereUuid('sessionId');

        Route::get('/history/{sessionId}', [
            AiAssistantController::class,
            'history',
        ])->whereUuid('sessionId');
    });
