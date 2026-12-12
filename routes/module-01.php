<?php

use App\Http\Controllers\Api\V1\AccessCatalogController;
use App\Http\Controllers\Api\V1\DepartmentWorkspaceController;
use App\Http\Controllers\Api\V1\HotelController;
use App\Http\Controllers\Api\V1\HotelSettingController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\UserAccountController;
use App\Http\Middleware\AcceptModuleOneJson;
use App\Http\Middleware\EnsureModuleOneAccess;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->name('module01.')
    ->middleware([AcceptModuleOneJson::class, 'api', 'auth:sanctum', EnsureBearerToken::class, 'throttle:120,1', EnsureModuleOneAccess::class])
    ->group(function (): void {
        Route::apiResource('organizations', OrganizationController::class)->except(['destroy', 'update']);
        Route::patch('organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
        Route::patch('organizations/{organization}/activate', [OrganizationController::class, 'activate'])->name('organizations.activate');
        Route::patch('organizations/{organization}/suspend', [OrganizationController::class, 'suspend'])->name('organizations.suspend');

        Route::apiResource('hotels', HotelController::class)->except('update');
        Route::patch('hotels/{hotel}', [HotelController::class, 'update'])->name('hotels.update');
        Route::patch('hotels/{hotel}/activate', [HotelController::class, 'activate'])->name('hotels.activate');
        Route::patch('hotels/{hotel}/suspend', [HotelController::class, 'suspend'])->name('hotels.suspend');
        Route::patch('hotels/{hotel}/restore', [HotelController::class, 'restore'])->name('hotels.restore')->withTrashed();
        Route::get('hotels/{hotel}/settings', [HotelSettingController::class, 'show'])->name('settings.show');
        Route::patch('hotels/{hotel}/settings', [HotelSettingController::class, 'update'])->name('settings.update');

        foreach (['organizations/{organization}', 'hotels/{hotel}'] as $tenant) {
            $name = str($tenant)->before('/')->toString();
            Route::get("{$tenant}/members", [MembershipController::class, 'index'])->name($name.'.members.index');
            Route::post("{$tenant}/members", [MembershipController::class, 'store'])->name($name.'.members.store');
            Route::patch("{$tenant}/members/{member}", [MembershipController::class, 'update'])->name($name.'.members.update')->whereUlid('member');
            Route::delete("{$tenant}/members/{member}", [MembershipController::class, 'destroy'])->name($name.'.members.destroy')->whereUlid('member');
        }

        Route::get('users', [UserAccountController::class, 'index'])->name('users.index');
        Route::post('users', [UserAccountController::class, 'store'])->name('users.store');
        Route::get('users/{user}', [UserAccountController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::patch('users/{user}', [UserAccountController::class, 'update'])->whereNumber('user')->name('users.update');
        Route::patch('users/{user}/suspend', [UserAccountController::class, 'suspend'])->whereNumber('user')->name('users.suspend');
        Route::patch('users/{user}/activate', [UserAccountController::class, 'activate'])->whereNumber('user')->name('users.activate');

        Route::get('hotels/{hotel}/department-workspace', [DepartmentWorkspaceController::class, 'show'])->name('department-workspace.show');

        Route::get('roles', [AccessCatalogController::class, 'roles'])->name('roles.index');
        Route::get('roles/{role}', [AccessCatalogController::class, 'role'])->name('roles.show')->whereUlid('role');
        Route::get('permissions', [AccessCatalogController::class, 'permissions'])->name('permissions.index');
        Route::post('hotels/{hotel}/roles', [AccessCatalogController::class, 'store'])->name('custom-roles.store');
        Route::patch('hotels/{hotel}/roles/{role}', [AccessCatalogController::class, 'update'])->name('custom-roles.update')->scopeBindings();
    });
