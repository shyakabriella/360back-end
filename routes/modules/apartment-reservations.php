<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentReservation\Controllers\ReservationController;
use App\Modules\ApartmentReservation\Middleware\ReservationAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/reservations')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('reservations.')
    ->where(['subject' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])
    ->group(function (): void {

        $access = ReservationAccess::class.':';

        Route::get('', [ReservationController::class, 'index'])->middleware($access.'view')->name('index');
        Route::get('inventory', [ReservationController::class, 'inventory'])->middleware($access.'view')->name('inventory');
        Route::get('guests', [ReservationController::class, 'guests'])->middleware($access.'view')->name('guests');
        Route::post('', [ReservationController::class, 'save'])->middleware($access.'create')->name('create');
        Route::patch('{subject}', [ReservationController::class, 'save'])->middleware($access.'update')->name('update');
        Route::patch('{subject}/confirm', [ReservationController::class, 'transition'])->middleware($access.'confirm')->name('confirm');
        Route::patch('{subject}/cancel', [ReservationController::class, 'transition'])->middleware($access.'cancel')->name('cancel');
        Route::patch('{subject}/no-show', [ReservationController::class, 'transition'])->middleware($access.'no_show')->name('no_show');
        Route::get('{subject}/history', [ReservationController::class, 'history'])->middleware($access.'history')->name('history');
        Route::get('{subject}', [ReservationController::class, 'show'])->middleware($access.'view')->name('show');
    });
