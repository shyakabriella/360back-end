<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuArchiveService
{
    public function __construct(
        private MenuService $menus,
        private MenuItemLifecycleService $items
    ) {}

    public function archiveMenu(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            if ($menu->isPublished()) {
                throw ValidationException::withMessages([
                    'menu' => 'Unpublish the menu before archiving.',
                ]);
            }

            $menu->forceFill([
                'status' => 'inactive',
                'published_at' => null,
            ])->save();

            $menu->delete();
        });
    }

    public function archiveCategory(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $category
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $category = $menu->categories()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($category->items()
                ->where('status', 'active')
                ->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Deactivate or archive active products first.',
                ]);
            }

            $category->forceFill([
                'status' => 'inactive',
            ])->save();

            $category->delete();
        });
    }

    public function archiveItem(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $item
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $item->forceFill([
                'status' => 'inactive',
                'availability_status' => 'temporarily_unavailable',
            ])->save();

            $item->delete();
        });
    }
}
