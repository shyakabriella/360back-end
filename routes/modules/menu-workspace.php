<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Menu\Controllers\MenuContentController;
use App\Modules\Menu\Controllers\MenuWorkspaceController;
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
            '/outlets/{outlet}/menus/{menu}/items/{item}/images/{image}/preview',
            [MenuContentController::class, 'preview']
        );

        Route::get(
            '/menu-workspace/outlets',
            [MenuWorkspaceController::class, 'outlets']
        );

        Route::prefix('outlets/{outlet}/menu-workspace')
            ->group(function () {
                Route::get(
                    'options',
                    [MenuWorkspaceController::class, 'options']
                );

                Route::get(
                    'statistics',
                    [MenuWorkspaceController::class, 'statistics']
                );

                Route::get(
                    'stations',
                    [MenuWorkspaceController::class, 'stations']
                );
            });
    });
