<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentAvailability\Controllers\AvailabilityBlockController;
use App\Modules\ApartmentAvailability\Controllers\AvailabilityController;
use App\Modules\ApartmentAvailability\Middleware\AvailabilityAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/availability')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('apartment-availability.')
    ->group(function (): void {

        $access = AvailabilityAccess::class.':';

        Route::get(
            'calendar',
            [AvailabilityController::class, 'calendar']
        )->middleware($access.'view')
            ->name('calendar');

        Route::get(
            'statistics',
            [AvailabilityController::class, 'statistics']
        )->middleware($access.'view')
            ->name('statistics');

        Route::get(
            'search',
            [AvailabilityController::class, 'search']
        )->middleware($access.'view')
            ->name('search');

        Route::get(
            'blocks',
            [AvailabilityBlockController::class, 'index']
        )->middleware($access.'view')
            ->name('blocks.index');

        Route::post(
            'blocks',
            [AvailabilityBlockController::class, 'store']
        )->middleware($access.'create')
            ->name('blocks.create');

        Route::get(
            'blocks/{block}',
            [AvailabilityBlockController::class, 'show']
        )->middleware($access.'view')
            ->name('blocks.show');

        Route::patch(
            'blocks/{block}',
            [AvailabilityBlockController::class, 'update']
        )->middleware($access.'update')
            ->name('blocks.update');

        Route::patch(
            'blocks/{block}/cancel',
            [AvailabilityBlockController::class, 'cancel']
        )->middleware($access.'cancel')
            ->name('blocks.cancel');

        Route::get(
            'blocks/{block}/history',
            [AvailabilityBlockController::class, 'history']
        )->middleware($access.'history')
            ->name('blocks.history');
    });
