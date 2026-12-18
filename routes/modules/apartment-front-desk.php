<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentFrontDesk\Controllers\FrontDeskController;
use App\Modules\ApartmentFrontDesk\Middleware\FrontDeskAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/front-desk')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('front-desk.')
    ->where(['subject' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])
    ->group(function (): void {

        $access = FrontDeskAccess::class.':';

        Route::get('', [FrontDeskController::class, 'index'])->middleware($access.'view')->name('index');
        Route::post('arrivals/{subject}', [FrontDeskController::class, 'arrive'])->middleware($access.'check_in')->name('arrive');
        Route::post('cleaning/{subject}', [FrontDeskController::class, 'clean'])->middleware($access.'clean')->name('clean');
        Route::get('stays/{subject}', [FrontDeskController::class, 'show'])->middleware($access.'view')->name('show');
        Route::get('stays/{subject}/identity', [FrontDeskController::class, 'identity'])->middleware($access.'identity')->name('identity');
        Route::get('stays/{subject}/identity/file', [FrontDeskController::class, 'document'])->middleware($access.'identity')->name('document');
        Route::get('stays/{subject}/history', [FrontDeskController::class, 'history'])->middleware($access.'history')->name('history');
        Route::post('stays/{subject}/checkout', [FrontDeskController::class, 'depart'])->middleware($access.'check_out')->name('depart');
        Route::post('stays/{subject}/transfer', [FrontDeskController::class, 'transfer'])->middleware($access.'transfer')->name('transfer');
        Route::post('stays/{subject}/extend', [FrontDeskController::class, 'extend'])->middleware($access.'extend')->name('extend');
        Route::post('stays/{subject}/guests', [FrontDeskController::class, 'guests'])->middleware($access.'guests')->name('guests');
        Route::post('stays/{subject}/charges', [FrontDeskController::class, 'charge'])->middleware($access.'charge')->name('charge');
    });
