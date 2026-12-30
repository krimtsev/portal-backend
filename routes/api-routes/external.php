<?php

use App\Http\Controllers;
use Illuminate\Support\Facades\Route;

Route::prefix('external/v1')
    ->middleware(['token.auth:external.access', 'maintenance'])
    ->group(function () {
        Route::post('login', [Controllers\Auth\ExternalAuthController::class, 'login']);

        Route::middleware('external.user')->group(function () {
            Route::post('logout', [Controllers\Auth\ExternalAuthController::class, 'logout']);
            Route::get('session', [Controllers\Auth\ExternalAuthController::class, 'session']);
        });

        // Анонимные заявки на возврат
        Route::post('tickets/refund', [Controllers\Tickets\TicketsExternalController::class, 'createRefund'])
            ->middleware('throttle:30,1');
    });
