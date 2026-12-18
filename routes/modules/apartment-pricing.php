<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentPricing\Controllers\PricingController;
use App\Modules\ApartmentPricing\Middleware\PricingAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/pricing-rates')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('apartment-pricing.')
    ->group(function (): void {

        $access = PricingAccess::class.':';

        Route::get('', [PricingController::class, 'index'])->middleware($access.'view')->name('index');
        Route::post('', [PricingController::class, 'store'])->middleware($access.'create')->name('store');
        Route::get('calculate', [PricingController::class, 'calculate'])->middleware($access.'calculate')->name('calculate');
        Route::patch('{rate}', [PricingController::class, 'update'])->middleware($access.'update')->name('update');
        Route::patch('{rate}/activate', [PricingController::class, 'activate'])->middleware($access.'activate')->name('activate');
        Route::patch('{rate}/deactivate', [PricingController::class, 'deactivate'])->middleware($access.'deactivate')->name('deactivate');
        Route::get('{rate}/history', [PricingController::class, 'history'])->middleware($access.'history')->name('history');
    });
