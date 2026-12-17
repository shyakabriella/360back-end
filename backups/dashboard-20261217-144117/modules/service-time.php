<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\ServiceTime\Controllers\MeasurementController;
use App\Modules\ServiceTime\Controllers\TargetController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware([
    'api', 'auth:sanctum', EnsureBearerToken::class, EnsureAccountIsActive::class,
    EnsurePasswordChanged::class, 'throttle:90,1,service-time',
])->group(function (): void {
    $measurements = static function (bool $outlet): void {
        Route::get('measurements', [MeasurementController::class, 'index']);
        foreach (['active', 'overdue', ...($outlet ? ['own', 'own-active', 'own-overdue'] : [])] as $view) {
            Route::get('measurements/'.$view, [MeasurementController::class, 'index'])->defaults('view', $view);
        }
        if ($outlet) {
            Route::get('measurements/stations/{assignedStation}', [MeasurementController::class, 'index'])
                ->whereUlid('assignedStation')->defaults('view', 'active');
        }
        Route::get('measurements/{measurement}', [MeasurementController::class, 'show'])->whereUlid('measurement');
        Route::get('measurements/{measurement}/history', [MeasurementController::class, 'history'])->whereUlid('measurement');
        foreach (['classify', 'invalidate'] as $operation) {
            Route::post('measurements/{measurement}/'.$operation, [MeasurementController::class, 'annotate'])
                ->whereUlid('measurement')->defaults('operation', $operation);
        }

        foreach (['summary', 'day', 'outlet', 'department', 'station', 'employee', 'delay'] as $dimension) {
            Route::get('reports/'.$dimension, [MeasurementController::class, 'summary'])->defaults('dimension', $dimension);
        }
        foreach (['kitchen', 'bar'] as $source) {
            Route::get('reports/'.$source, [MeasurementController::class, 'summary'])
                ->defaults('report_source', $source)->defaults('dimension', 'station');
        }
        Route::get('dashboard', [MeasurementController::class, 'summary']);
    };

    Route::prefix('hotels/{hotel}/outlets/{outlet}/service-time')->whereUlid(['hotel', 'outlet'])
        ->group(fn () => $measurements(true));

    Route::prefix('hotels/{hotel}/service-time')->whereUlid('hotel')->group(function () use ($measurements): void {
        $measurements(false);
        Route::get('targets', [TargetController::class, 'index']);
        Route::post('targets', [TargetController::class, 'store']);
    });

    Route::get('service-time/targets', [TargetController::class, 'index']);
    Route::post('service-time/targets', [TargetController::class, 'store']);
});
