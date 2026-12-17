<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\CustomerSession\Middleware\AuthenticateCustomerSession;
use App\Modules\ServiceRequest\Controllers\CustomerRequestController;
use App\Modules\ServiceRequest\Controllers\StaffRequestController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::prefix('customer/service-requests')
        ->middleware([
            'throttle:120,1,service-request-customer',
            AuthenticateCustomerSession::class,
        ])->group(function () {

            Route::get('/', [
                CustomerRequestController::class,
                'index',
            ]);

            Route::post('/', [
                CustomerRequestController::class,
                'store',
            ])->middleware('throttle:service-request-customer-write');

            Route::get('{serviceRequest}', [
                CustomerRequestController::class,
                'show',
            ])->whereUlid('serviceRequest');

            Route::post('{serviceRequest}/withdraw', [
                CustomerRequestController::class,
                'withdraw',
            ])->whereUlid('serviceRequest')->middleware('throttle:service-request-customer-write');
        });

    Route::prefix(
        'hotels/{hotel:public_id}/outlets/{outlet}/service-requests'
    )->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        'throttle:120,1',
    ])->group(function () {

        Route::get('/', [
            StaffRequestController::class,
            'index',
        ]);

        Route::prefix('{serviceRequest}')
            ->whereUlid('serviceRequest')
            ->group(function () {

                Route::get('/', [
                    StaffRequestController::class,
                    'show',
                ]);

                Route::patch('status', [
                    StaffRequestController::class,
                    'transition',
                ]);

                Route::patch('priority', [
                    StaffRequestController::class,
                    'priority',
                ]);

                Route::post('escalate', [
                    StaffRequestController::class,
                    'escalate',
                ]);

                Route::get('history', [
                    StaffRequestController::class,
                    'history',
                ]);
            });
    });
});
