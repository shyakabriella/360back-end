<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentUnit\Controllers\ApartmentUnitController;
use App\Modules\ApartmentUnit\Middleware\ApartmentUnitAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/apartment-units')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('apartment-units.')
    ->group(function (): void {

        $access = ApartmentUnitAccess::class.':';

        Route::get(
            '/',
            [ApartmentUnitController::class, 'index']
        )->middleware($access.'view')
            ->name('index');

        Route::get(
            'statistics',
            [ApartmentUnitController::class, 'statistics']
        )->middleware($access.'view')
            ->name('statistics');

        Route::post(
            '/',
            [ApartmentUnitController::class, 'store']
        )->middleware($access.'create')
            ->name('create');

        Route::get(
            '{unit}',
            [ApartmentUnitController::class, 'show']
        )->whereUlid('unit')
            ->middleware($access.'view')
            ->name('show');

        Route::patch(
            '{unit}',
            [ApartmentUnitController::class, 'update']
        )->whereUlid('unit')
            ->middleware($access.'update')
            ->name('update');

        Route::delete(
            '{unit}',
            [ApartmentUnitController::class, 'destroy']
        )->whereUlid('unit')
            ->middleware($access.'delete')
            ->name('delete');

        Route::patch(
            '{unit}/restore',
            [ApartmentUnitController::class, 'restore']
        )->whereUlid('unit')
            ->middleware($access.'restore')
            ->name('restore');

        Route::patch(
            '{unit}/activate',
            [ApartmentUnitController::class, 'activate']
        )->whereUlid('unit')
            ->middleware($access.'activate')
            ->name('activate');

        Route::patch(
            '{unit}/deactivate',
            [ApartmentUnitController::class, 'deactivate']
        )->whereUlid('unit')
            ->middleware($access.'deactivate')
            ->name('deactivate');

        Route::patch(
            '{unit}/maintenance',
            [ApartmentUnitController::class, 'maintenance']
        )->whereUlid('unit')
            ->middleware($access.'maintenance')
            ->name('maintenance');

        Route::patch(
            '{unit}/reorder',
            [ApartmentUnitController::class, 'reorder']
        )->whereUlid('unit')
            ->middleware($access.'reorder')
            ->name('reorder');

        Route::get(
            '{unit}/history',
            [ApartmentUnitController::class, 'history']
        )->whereUlid('unit')
            ->middleware($access.'history')
            ->name('history');
    });
