<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\ServiceRequest\Controllers\ServiceRequestWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel:public_id}')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        'throttle:120,1',
    ])
    ->group(function () {

        Route::get(
            'service-request-workspace/outlets',
            [ServiceRequestWorkspaceController::class, 'outlets']
        );

        Route::prefix(
            'outlets/{outlet}/service-request-workspace'
        )->group(function () {

            Route::get(
                'options',
                [ServiceRequestWorkspaceController::class, 'options']
            );

            Route::get(
                'statistics',
                [ServiceRequestWorkspaceController::class, 'statistics']
            );
        });
    });
