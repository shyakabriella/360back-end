<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\QrCode\Controllers\QrWorkspaceController;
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
            '/qr-workspace/outlets',
            [QrWorkspaceController::class, 'outlets']
        );

        Route::get(
            '/outlets/{outlet}/qr-workspace/options',
            [QrWorkspaceController::class, 'options']
        );

        Route::get(
            '/outlets/{outlet}/qr-workspace/statistics',
            [QrWorkspaceController::class, 'statistics']
        );

        Route::get(
            '/outlets/{outlet}/qr-workspace/tables',
            [QrWorkspaceController::class, 'tables']
        );

    });
