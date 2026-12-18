<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentMaintenance\Controllers\MaintenanceController;
use App\Modules\ApartmentMaintenance\Middleware\MaintenanceAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/maintenance')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        LockHotelForMutation::class,
    ])
    ->name('maintenance.')
    ->where(['subject' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])
    ->group(function (): void {

        $access = MaintenanceAccess::class.':';

        Route::get('', [MaintenanceController::class, 'index'])->middleware($access.'view')->name('view');
        Route::post('', [MaintenanceController::class, 'save'])->middleware($access.'create')->name('create');
        Route::patch('{subject}', [MaintenanceController::class, 'save'])->middleware($access.'update')->name('save');
        Route::patch('{subject}/status', [MaintenanceController::class, 'transition'])->middleware($access.'status')->name('transition');
        Route::post('{subject}/entries', [MaintenanceController::class, 'entry'])->middleware($access.'attach')->name('entry');
        Route::get('{subject}/files/{file}/file', [MaintenanceController::class, 'download'])->middleware($access.'view')->name('download');
        Route::get('{subject}/history', [MaintenanceController::class, 'history'])->middleware($access.'history')->name('history');
        Route::get('{subject}', [MaintenanceController::class, 'show'])->middleware($access.'view')->name('show');
    });
