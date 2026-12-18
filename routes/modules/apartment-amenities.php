<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentAmenity\Controllers\AmenityController;
use App\Modules\ApartmentAmenity\Middleware\AmenityAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/amenities')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('amenities.')
    ->where(['subject' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])
    ->group(function (): void {

        $access = AmenityAccess::class.':';

        Route::get('', [AmenityController::class, 'index'])->middleware($access.'view')->name('view');
        Route::post('', [AmenityController::class, 'save'])->middleware($access.'create')->name('create');
        Route::post('groups', [AmenityController::class, 'group'])->middleware($access.'categories')->name('groups.post');
        Route::patch('groups/{subject}', [AmenityController::class, 'group'])->middleware($access.'categories')->name('groups.patch');
        Route::patch('{subject}', [AmenityController::class, 'save'])->middleware($access.'update')->name('update');
        Route::patch('{subject}/activate', [AmenityController::class, 'toggle'])->middleware($access.'activate')->name('activate');
        Route::patch('{subject}/deactivate', [AmenityController::class, 'toggle'])->middleware($access.'deactivate')->name('deactivate');
        Route::patch('{subject}/assignments', [AmenityController::class, 'assign'])->middleware($access.'assign')->name('assign');
        Route::get('{subject}/history', [AmenityController::class, 'history'])->middleware($access.'history')->name('history');
    });
Route::get('v1/public/hotels/{hotel}/amenities', [AmenityController::class, 'published'])->middleware('throttle:180,1')->name('amenities.public');
