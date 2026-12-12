<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Department\Controllers\DepartmentAssignmentController;
use App\Modules\Department\Controllers\DepartmentController;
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
            'department-templates',
            [DepartmentController::class, 'templates']
        );

        Route::prefix('hotels/{hotel}/departments')
            ->group(function () {
                Route::get('/', [
                    DepartmentController::class, 'index',
                ]);

                Route::post('/', [
                    DepartmentController::class, 'store',
                ]);

                Route::post('/initialize', [
                    DepartmentController::class, 'initialize',
                ]);

                Route::prefix('{department}')->group(function () {
                    Route::get('/', [
                        DepartmentController::class, 'show',
                    ]);

                    Route::patch('/', [
                        DepartmentController::class, 'update',
                    ]);

                    Route::delete('/', [
                        DepartmentController::class, 'destroy',
                    ]);

                    Route::patch('/activate', [
                        DepartmentController::class, 'activate',
                    ]);

                    Route::patch('/deactivate', [
                        DepartmentController::class, 'deactivate',
                    ]);

                    Route::get('/members', [
                        DepartmentAssignmentController::class,
                        'members',
                    ]);

                    Route::post('/members', [
                        DepartmentAssignmentController::class,
                        'assignMember',
                    ]);

                    Route::delete('/members/{user}', [
                        DepartmentAssignmentController::class,
                        'removeMember',
                    ])->whereNumber('user');

                    Route::get('/managers', [
                        DepartmentAssignmentController::class,
                        'managers',
                    ]);

                    Route::post('/managers', [
                        DepartmentAssignmentController::class,
                        'assignManager',
                    ]);

                    Route::delete('/managers/{user}', [
                        DepartmentAssignmentController::class,
                        'removeManager',
                    ])->whereNumber('user');
                });
            });
    });
