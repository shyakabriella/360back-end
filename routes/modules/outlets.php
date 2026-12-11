<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Outlet\Controllers\OutletConfigurationController;
use App\Modules\Outlet\Controllers\OutletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/outlets')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
    ])
    ->group(function () {
        Route::get('/', [
            OutletController::class, 'index',
        ]);

        Route::post('/', [
            OutletController::class, 'store',
        ]);

        Route::prefix('{outlet}')->group(function () {
            Route::get('/', [
                OutletController::class, 'show',
            ]);

            Route::patch('/', [
                OutletController::class, 'update',
            ]);

            Route::patch('/activate', [
                OutletController::class, 'activate',
            ]);

            Route::patch('/deactivate', [
                OutletController::class, 'deactivate',
            ]);

            Route::post('/open', [
                OutletController::class, 'open',
            ]);

            Route::post('/close', [
                OutletController::class, 'close',
            ]);

            Route::get('/areas', [
                OutletConfigurationController::class, 'areas',
            ]);

            Route::post('/areas', [
                OutletConfigurationController::class, 'storeArea',
            ]);

            Route::put('/areas/{area}', [
                OutletConfigurationController::class, 'updateArea',
            ]);

            Route::get('/stations', [
                OutletConfigurationController::class, 'stations',
            ]);

            Route::post('/stations', [
                OutletConfigurationController::class, 'storeStation',
            ]);

            Route::put('/stations/{station}', [
                OutletConfigurationController::class, 'updateStation',
            ]);

            Route::get('/hours', [
                OutletConfigurationController::class, 'hours',
            ]);

            Route::put('/hours', [
                OutletConfigurationController::class, 'updateHours',
            ]);

            Route::get('/members', [
                OutletConfigurationController::class, 'members',
            ]);

            Route::post('/members', [
                OutletConfigurationController::class, 'assignMember',
            ]);

            Route::delete('/members/{user}', [
                OutletConfigurationController::class, 'removeMember',
            ])->whereNumber('user');
        });
    });
