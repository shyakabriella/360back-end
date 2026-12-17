<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\Authentication\Controllers\AuthController;
use App\Modules\Authentication\Controllers\HotelContextController;
use App\Modules\Authentication\Controllers\PasswordController;
use App\Modules\Authentication\Controllers\ProfileController;
use App\Modules\Authentication\Controllers\SessionController;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login');

    Route::post('/forgot-password', [PasswordController::class, 'forgot'])
        ->middleware('throttle:3,5');

    Route::post('/reset-password', [PasswordController::class, 'reset'])
        ->middleware('throttle:5,5');

    Route::middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
    ])->group(function () {
        Route::get('/hotels', [HotelContextController::class, 'index'])->name('auth.hotels.index');
        Route::post('/hotels/{hotel}/select', [HotelContextController::class, 'select'])
            ->whereUlid('hotel')->middleware(LockHotelForMutation::class)->name('auth.hotels.select');

        Route::get('/me', [AuthController::class, 'me']);

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::post('/logout-all', [AuthController::class, 'logoutAll']);

        Route::post('/change-password', [PasswordController::class, 'change'])
            ->middleware('throttle:5,5');

        Route::middleware(EnsurePasswordChanged::class)
            ->group(function () {
                Route::patch('/me', [ProfileController::class, 'update'])->middleware('throttle:10,1');
                Route::match(['post', 'delete'], '/me/photo', [ProfileController::class, 'photo'])->middleware('throttle:10,1');
                Route::delete('/sessions/others', [SessionController::class, 'others']);
                Route::get('/sessions', [SessionController::class, 'index']);

                Route::delete('/sessions/{id}', [SessionController::class, 'destroy'])
                    ->whereNumber('id');

                Route::get('/login-history', [SessionController::class, 'loginHistory']);
            });
    });
});
