<?php

use App\Http\Middleware\AcceptModuleOneJson;
use App\Http\Middleware\EnsureModuleOneAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Business\Controllers\BusinessController;
use App\Modules\Business\Controllers\BusinessManagementController;
use App\Modules\Business\Controllers\BusinessProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/platform')
    ->middleware([
        AcceptModuleOneJson::class,
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureModuleOneAccess::class,
        'throttle:60,1',
    ])
    ->group(function (): void {
        Route::get('businesses', [
            BusinessController::class, 'index',
        ]);

        Route::post('businesses', [
            BusinessController::class, 'store',
        ]);

        Route::get('dashboard', [
            BusinessController::class, 'statistics',
        ]);
    });

Route::prefix('v1/business-workspace')
    ->middleware([
        AcceptModuleOneJson::class,
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        'throttle:60,1',
    ])
    ->group(function (): void {
        $controller = BusinessProfileController::class;

        Route::get('context', [$controller, 'context']);

        Route::get('{business}/profile', [$controller, 'show']);
        Route::patch('{business}/profile', [$controller, 'update']);

        Route::post('{business}/branding/{kind}', [$controller, 'upload'])
            ->whereIn('kind', ['logo', 'cover']);

        Route::get('{business}/branding/{kind}', [$controller, 'image'])
            ->whereIn('kind', ['logo', 'cover']);

        Route::post('{business}/complete', [$controller, 'complete']);

        Route::get('{business}/dashboard', [$controller, 'dashboard']);
    });

Route::prefix('v1/platform')
    ->middleware([
        AcceptModuleOneJson::class,
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
        'throttle:30,1',
    ])
    ->group(function (): void {
        $controller = BusinessManagementController::class;

        Route::get(
            'businesses/{business}/invitation',
            [$controller, 'invitation']
        );

        Route::post(
            'businesses/{business}/invitation/resend',
            [$controller, 'resend']
        );

        Route::get(
            'businesses/{business}/modules',
            [$controller, 'modules']
        );

        Route::patch(
            'businesses/{business}/modules',
            [$controller, 'updateModules']
        );
    });
