<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\CustomerSession\Controllers\CustomerCredentialController;
use App\Modules\CustomerSession\Controllers\PublicCustomerSessionController;
use App\Modules\CustomerSession\Controllers\SessionParticipantController;
use App\Modules\CustomerSession\Controllers\StaffCustomerSessionController;
use App\Modules\CustomerSession\Middleware\AuthenticateCustomerSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post('public/customer-sessions', [
        PublicCustomerSessionController::class, 'store',
    ])->middleware('throttle:5,1');

    Route::get('customer/session', [
        PublicCustomerSessionController::class, 'current',
    ])->middleware([
        'throttle:60,1',
        AuthenticateCustomerSession::class,
    ]);

    Route::prefix(
        'hotels/{hotel}/outlets/{outlet}/customer-sessions'
    )->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
    ])->group(function () {

        Route::get('/', [
            StaffCustomerSessionController::class, 'index',
        ]);

        Route::prefix('{session}')->group(function () {

            Route::get('/', [
                StaffCustomerSessionController::class, 'show',
            ]);

            Route::post('/approve', [
                StaffCustomerSessionController::class, 'approve',
            ]);

            Route::post('/reject', [
                StaffCustomerSessionController::class, 'reject',
            ]);

            Route::post('/request-payment', [
                StaffCustomerSessionController::class, 'requestPayment',
            ]);

            Route::post('/close', [
                StaffCustomerSessionController::class, 'close',
            ]);

            Route::get('/history', [
                StaffCustomerSessionController::class, 'history',
            ]);
        });
    });
});

// Module 09 participant and credential routes

Route::prefix('v1')->group(function () {

    Route::post(
        'public/customer-sessions/join',
        [
            CustomerCredentialController::class,
            'join',
        ]
    )->middleware('throttle:10,1');

    Route::post(
        'customer/session/renew',
        [
            CustomerCredentialController::class,
            'renew',
        ]
    )->middleware([
        'throttle:10,1',
        AuthenticateCustomerSession::class,
    ]);

    Route::prefix(
        'hotels/{hotel}/outlets/{outlet}/customer-sessions/{session}'
    )->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
    ])->group(function () {

        Route::get('participants', [
            SessionParticipantController::class,
            'index',
        ]);

        Route::post('invitations', [
            SessionParticipantController::class,
            'invite',
        ])->middleware('throttle:20,1');

        Route::delete('participants/{participant}', [
            SessionParticipantController::class,
            'revoke',
        ])->whereUlid('participant');

    });
});
