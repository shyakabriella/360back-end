<?php

use App\Modules\Authentication\Middleware\EnsureAccountIsActive;
use App\Modules\Authentication\Middleware\EnsureBearerToken;
use App\Modules\Authentication\Middleware\EnsurePasswordChanged;
use App\Modules\Menu\Controllers\MenuManagementController as Catalog;
use App\Modules\Menu\Controllers\MenuOptionController as Options;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/hotels/{hotel}/outlets/{outlet}/menus')
    ->middleware([
        'auth:sanctum',
        EnsureBearerToken::class,
        EnsureAccountIsActive::class,
        EnsurePasswordChanged::class,
    ])
    ->group(function () {

        Route::get('/', [Catalog::class, 'index']);
        Route::post('/', [Catalog::class, 'store']);

        Route::prefix('{menu}')->group(function () {

            Route::get('/', [Catalog::class, 'show']);
            Route::patch('/', [Catalog::class, 'update']);
            Route::delete('/', [Catalog::class, 'archive']);

            Route::post('publish', [Catalog::class, 'publish']);
            Route::post('unpublish', [Catalog::class, 'unpublish']);

            Route::get('categories', [Catalog::class, 'categories']);
            Route::post('categories', [Catalog::class, 'storeCategory']);

            Route::patch(
                'categories/{category}',
                [Catalog::class, 'updateCategory']
            );

            Route::delete(
                'categories/{category}',
                [Catalog::class, 'archiveCategory']
            );

            Route::get('items', [Catalog::class, 'items']);
            Route::post('items', [Catalog::class, 'storeItem']);

            Route::get(
                'modifier-groups',
                [Options::class, 'groups']
            );

            Route::post(
                'modifier-groups',
                [Options::class, 'storeGroup']
            );

            Route::get(
                'option-price-history',
                [Options::class, 'priceHistory']
            );

            Route::prefix('modifier-groups/{group}')
                ->group(function () {

                    Route::patch('/', [Options::class, 'updateGroup']);
                    Route::delete('modifiers/{modifier}', [Options::class, 'archiveModifier']);

                    Route::post(
                        'modifiers',
                        [Options::class, 'storeModifier']
                    );

                    Route::patch(
                        'modifiers/{modifier}',
                        [Options::class, 'updateModifier']
                    );

                    Route::patch(
                        'modifiers/{modifier}/price',
                        [Options::class, 'modifierPrice']
                    );
                });

            Route::prefix('items/{item}')->group(function () {

                Route::get('/', [Catalog::class, 'showItem']);
                Route::patch('/', [Catalog::class, 'updateItem']);
                Route::delete('/', [Catalog::class, 'archiveItem']);

                Route::patch(
                    'availability',
                    [Catalog::class, 'availability']
                );

                Route::patch('price', [Catalog::class, 'price']);

                Route::get(
                    'price-history',
                    [Catalog::class, 'priceHistory']
                );

                Route::get(
                    'variants',
                    [Options::class, 'variants']
                );

                Route::post(
                    'variants',
                    [Options::class, 'storeVariant']
                );

                Route::patch(
                    'variants/{variant}',
                    [Options::class, 'updateVariant']
                );

                Route::delete('variants/{variant}', [Options::class, 'archiveVariant']);

                Route::patch(
                    'variants/{variant}/price',
                    [Options::class, 'variantPrice']
                );

                Route::put(
                    'modifier-groups/{group}',
                    [Options::class, 'attachGroup']
                );

                Route::delete(
                    'modifier-groups/{group}',
                    [Options::class, 'detachGroup']
                );
            });
        });
    });
