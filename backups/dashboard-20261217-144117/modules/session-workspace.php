<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\CustomerSession\Controllers\SessionWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
        'throttle:120,1',
    ])
    ->group(function () {
        Route::get(
            '/session-workspace/outlets',
            [SessionWorkspaceController::class, 'outlets']
        );

        Route::get(
            '/outlets/{outlet}/session-workspace/options',
            [SessionWorkspaceController::class, 'options']
        );

        Route::get(
            '/outlets/{outlet}/session-workspace/statistics',
            [SessionWorkspaceController::class, 'statistics']
        );
    });
