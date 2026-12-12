<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Settings\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->group(function () {

        Route::get(
            '/configuration/defaults',
            [SettingsController::class, 'defaults']
        );

        Route::prefix('hotels/{hotel}/configuration')
            ->group(function () {

                Route::get('/', [
                    SettingsController::class,
                    'index',
                ]);

                Route::get('/categories', [
                    SettingsController::class,
                    'categories',
                ]);

                Route::get('/{category}', [
                    SettingsController::class,
                    'show',
                ]);

                Route::patch('/{category}', [
                    SettingsController::class,
                    'update',
                ]);

                Route::post('/{category}/reset', [
                    SettingsController::class,
                    'reset',
                ]);

            });
    });
