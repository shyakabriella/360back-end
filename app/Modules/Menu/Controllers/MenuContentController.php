<?php

namespace App\Modules\Menu\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemImage;
use App\Models\Outlet;
use App\Modules\Menu\Policies\MenuScopeAuthorization;
use App\Modules\Menu\Services\MenuImageService;
use App\Modules\Menu\Services\MenuTranslationService;
use Illuminate\Http\Request;

class MenuContentController extends Controller
{
    public function __construct(private MenuScopeAuthorization $scope) {}

    public function images(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ) {
        $this->scope->authorize(
            'menus.images.manage',
            $hotel, $outlet, $menu, $item
        );

        return response()->json([
            'data' => $item->images()
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function upload(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuImageService $service
    ) {
        $this->scope->authorize(
            'menus.images.manage',
            $hotel, $outlet, $menu, $item
        );

        $data = $request->validate([
            'image' => ['required', 'file'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'data' => $service->upload(
                $hotel,
                $outlet,
                $menu,
                $item,
                $data['image'],
                $data['alt_text'] ?? null
            ),
        ], 201);
    }

    public function primary(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemImage $image,
        MenuImageService $service
    ) {
        $this->scope->authorize(
            'menus.images.manage',
            $hotel, $outlet, $menu, $item
        );

        abort_unless(
            (int) $image->menu_item_id === (int) $item->id,
            404
        );

        return response()->json([
            'data' => $service->setPrimary(
                $hotel, $outlet, $menu, $item, $image
            ),
        ]);
    }

    public function remove(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemImage $image,
        MenuImageService $service
    ) {
        $this->scope->authorize(
            'menus.images.manage',
            $hotel, $outlet, $menu, $item
        );

        abort_unless(
            (int) $image->menu_item_id === (int) $item->id,
            404
        );

        $service->remove(
            $hotel, $outlet, $menu, $item, $image
        );

        return response()->noContent();
    }

    public function translate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        string $type,
        string $record,
        MenuTranslationService $service
    ) {
        $this->scope->authorize(
            'menus.translations.manage',
            $hotel, $outlet, $menu
        );

        $result = $service->update(
            $hotel,
            $outlet,
            $menu,
            $type,
            $record,
            $request->all()
        );

        return response()->json([
            'data' => [
                'public_id' => $result->public_id,
                'translations' => $result->translations,
            ],
        ]);
    }
}
