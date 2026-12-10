<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\QrCode\Controllers\PublicQrController;
use App\Modules\QrCode\Controllers\TableQrCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    Route::post(
        'public/qr/resolve',
        [PublicQrController::class, 'resolve']
    )->middleware('throttle:60,1');

    Route::prefix('hotels/{hotel}/outlets/{outlet}')
        ->middleware([
            'auth:sanctum',
            EnsureBearerToken::class,
            EnsureAccountIsActive::class,
            EnsurePasswordChanged::class,
        ])
        ->group(function () {

            Route::get('qr-codes', [
                TableQrCodeController::class, 'index',
            ]);

            Route::post('qr-codes/bulk', [
                TableQrCodeController::class, 'bulkGenerate',
            ])->middleware('throttle:10,1');

            Route::prefix('tables/{table}/qr-code')
                ->group(function () {

                    Route::get('/', [
                        TableQrCodeController::class, 'show',
                    ]);

                    Route::post('/generate', [
                        TableQrCodeController::class, 'generate',
                    ]);

                    Route::post('/regenerate', [
                        TableQrCodeController::class, 'regenerate',
                    ])->middleware('throttle:10,1');

                    Route::post('/revoke', [
                        TableQrCodeController::class, 'revoke',
                    ]);

                    Route::get('/download', [
                        TableQrCodeController::class, 'download',
                    ]);

                    Route::get('/print', [
                        TableQrCodeController::class, 'printCard',
                    ]);

                    Route::get('/history', [
                        TableQrCodeController::class, 'history',
                    ]);

                });
        });
});
