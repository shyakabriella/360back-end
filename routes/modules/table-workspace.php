<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Table\Controllers\TableWorkspaceController;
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
            '/table-workspace/outlets',
            [TableWorkspaceController::class, 'outlets']
        );

        Route::get(
            '/outlets/{outlet}/table-workspace/options',
            [TableWorkspaceController::class, 'options']
        );

        Route::get(
            '/outlets/{outlet}/table-workspace/statistics',
            [TableWorkspaceController::class, 'statistics']
        );
    });
