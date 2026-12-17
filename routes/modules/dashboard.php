<?php

use App\Http\Middleware\AcceptModuleOneJson;
use App\Http\Middleware\EnsureModuleOneAccess;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Dashboard\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/platform/dashboard')
    ->middleware([
        AcceptModuleOneJson::class,
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        EnsureModuleOneAccess::class,
        'throttle:60,1',
    ])
    ->group(function () {

        Route::get(
            '/statistics',
            [DashboardController::class, 'statistics']
        )->name('dashboard.platform.statistics');

        Route::get(
            '/charts',
            [DashboardController::class, 'charts']
        )->name('dashboard.platform.charts');

        Route::get(
            '/recent-businesses',
            [DashboardController::class, 'recentBusinesses']
        )->name('dashboard.platform.recent-businesses');

        Route::get(
            '/activities',
            [DashboardController::class, 'activities']
        )->name('dashboard.platform.activities');

    });
