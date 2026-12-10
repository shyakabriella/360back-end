<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\CustomerSession\Middleware\AuthenticateCustomerSession;
use App\Modules\Menu\Controllers\CustomerMenuController;
use App\Modules\Menu\Controllers\MenuContentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::prefix('customer/menu')
        ->middleware([
            AuthenticateCustomerSession::class,
            'throttle:120,1',
        ])->group(function () {

            Route::get('/', [
                CustomerMenuController::class,
                'index',
            ]);

            Route::get('/images/{image}', [
                CustomerMenuController::class,
                'image',
            ])->whereUlid('image');
        });

    Route::prefix(
        'hotels/{hotel}/outlets/{outlet}/menus/{menu}'
    )->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
    ])->group(function () {

        Route::put(
            'translations/{type}/{record}',
            [
                MenuContentController::class,
                'translate',
            ]
        )->whereUlid('record');

        Route::prefix('items/{item}/images')
            ->group(function () {

                Route::get('/', [
                    MenuContentController::class,
                    'images',
                ]);

                Route::post('/', [
                    MenuContentController::class,
                    'upload',
                ])->middleware('throttle:20,1');

                Route::patch('{image}/primary', [
                    MenuContentController::class,
                    'primary',
                ]);

                Route::delete('{image}', [
                    MenuContentController::class,
                    'remove',
                ]);
            });
    });
});
