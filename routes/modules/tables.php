<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Table\Controllers\TableController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/outlets/{outlet}/tables')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->group(function () {
        Route::get('/', [
            TableController::class, 'index',
        ]);

        Route::post('/', [
            TableController::class, 'store',
        ]);

        Route::post('/bulk', [
            TableController::class, 'bulkStore',
        ]);

        Route::put('/layout', [
            TableController::class, 'updateLayout',
        ]);

        Route::prefix('{table}')->group(function () {
            Route::get('/', [
                TableController::class, 'show',
            ]);

            Route::patch('/', [
                TableController::class, 'update',
            ]);

            Route::patch('/activate', [
                TableController::class, 'activate',
            ]);

            Route::patch('/deactivate', [
                TableController::class, 'deactivate',
            ]);

            Route::patch('/status', [
                TableController::class, 'changeStatus',
            ]);

            Route::get('/history', [
                TableController::class, 'history',
            ]);
        });
    });
