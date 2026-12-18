<?php

use App\Http\Middleware\LockHotelForMutation;
use App\Modules\ApartmentCategory\Controllers\CategoryController;
use App\Modules\ApartmentCategory\Controllers\ImageController;
use App\Modules\ApartmentCategory\Controllers\PublicCategoryController;
use App\Modules\ApartmentCategory\Middleware\CategoryAccess;
use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/public/hotels/{hotel}/apartment-categories')->middleware('throttle:180,1')->group(function (): void {
    Route::get('/', [PublicCategoryController::class, 'index'])->name('apartments.public.index');
    Route::get('featured', [PublicCategoryController::class, 'index'])->name('apartments.public.featured');
    Route::get('media/{photo}', [PublicCategoryController::class, 'media'])->whereUlid('photo')->name('apartments.media');
    Route::get('{slug}', [PublicCategoryController::class, 'show'])->name('apartments.public.show');
});
Route::prefix('v1/hotels/{hotel}/apartment-categories')->scopeBindings()->middleware(['auth:sanctum', EnsureBearerToken::class, EnsureAccountIsActive::class, EnsurePasswordChanged::class, LockHotelForMutation::class])->group(function (): void {
    $access = CategoryAccess::class.':';
    Route::get('/', [CategoryController::class, 'index'])->middleware($access.'view');
    Route::post('/', [CategoryController::class, 'store'])->middleware($access.'create');
    Route::get('statistics', [CategoryController::class, 'statistics'])->middleware($access.'view');
    Route::patch('reorder', [CategoryController::class, 'reorder'])->middleware($access.'reorder');
    Route::get('{category}', [CategoryController::class, 'show'])->middleware($access.'view');
    Route::patch('{category}', [CategoryController::class, 'update'])->middleware($access.'update');
    Route::delete('{category}', [CategoryController::class, 'transition'])->middleware($access.'delete')->name('apartments.delete');
    Route::patch('{category}/restore', [CategoryController::class, 'transition'])->withTrashed()->middleware($access.'restore')->name('apartments.restore');
    foreach (['activate' => 'update', 'deactivate' => 'update', 'publish' => 'publish', 'unpublish' => 'publish', 'feature' => 'update', 'unfeature' => 'update'] as $action => $permission) {
        Route::patch('{category}/'.$action, [CategoryController::class, 'transition'])->middleware($access.$permission)->name('apartments.'.$action);
    }
    Route::prefix('{category}/images')->group(function () use ($access): void {
        Route::get('/', [ImageController::class, 'index'])->middleware($access.'view');
        Route::get('{image}/file', [ImageController::class, 'stream'])->middleware($access.'view')->name('apartments.file');
        Route::middleware($access.'images')->group(function (): void {
            Route::post('/', [ImageController::class, 'mutate'])->name('apartments.upload');
            Route::patch('reorder', [ImageController::class, 'mutate'])->name('apartments.image-order');
            Route::patch('{image}', [ImageController::class, 'mutate'])->name('apartments.metadata');
            Route::patch('{image}/cover', [ImageController::class, 'mutate'])->name('apartments.cover');
            Route::delete('{image}', [ImageController::class, 'mutate'])->name('apartments.remove');
        });
    });
});
