<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\WaiterAssignment\Controllers\WaiterAllocationController;
use App\Modules\WaiterAssignment\Controllers\WaiterProfileController;
use App\Modules\WaiterAssignment\Controllers\WaiterReportController;
use Illuminate\Support\Facades\Route;

Route::prefix(
    'v1/hotels/{hotel}/outlets/{outlet}/waiter-assignment'
)->middleware([
    'auth:sanctum',
    EnsureBearerToken::class,
    EnsureAccountIsActive::class,
    EnsurePasswordChanged::class,
])->group(function () {

    Route::get('profiles', [
        WaiterProfileController::class,
        'index',
    ]);

    Route::prefix('profiles/{profile}')
        ->whereUlid('profile')
        ->group(function () {
            Route::get('/', [
                WaiterProfileController::class,
                'show',
            ]);

            Route::patch('/', [
                WaiterProfileController::class,
                'update',
            ]);

            Route::patch('availability', [
                WaiterProfileController::class,
                'availability',
            ]);

            Route::patch('status', [
                WaiterProfileController::class,
                'status',
            ]);
        });

    Route::get('tables', [
        WaiterAllocationController::class,
        'tables',
    ]);

    Route::post('tables/{table}/assign', [
        WaiterAllocationController::class,
        'assignTable',
    ])->whereUlid('table');

    Route::post('tables/{table}/auto-assign', [
        WaiterAllocationController::class,
        'autoAssign',
    ])->whereUlid('table');

    Route::post('table-assignments/{assignment}/release', [
        WaiterAllocationController::class,
        'release',
    ])->whereUlid('assignment');

    Route::post('sessions/{session}/assign', [
        WaiterAllocationController::class,
        'assignSession',
    ])->whereUlid('session');

    Route::post('sessions/{session}/transfer', [
        WaiterAllocationController::class,
        'transferSession',
    ])->whereUlid('session');

    Route::post('requests/{serviceRequest}/assign', [
        WaiterAllocationController::class,
        'assignRequest',
    ])->whereUlid('serviceRequest');

    Route::get('workload', [
        WaiterReportController::class,
        'workload',
    ]);

    Route::get('history', [
        WaiterReportController::class,
        'history',
    ]);
});
