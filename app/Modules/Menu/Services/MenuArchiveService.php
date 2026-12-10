<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Models\User;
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
        Menu $menu,
        ?User $actor = null
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $actor) {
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

            if (! $menu->delete()) {
                throw new \RuntimeException('Catalog archive was cancelled.');
            }

            MenuLifecycleAudit::record('archived', $menu, $menu, $actor);
        });
    }

    public function archiveCategory(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        ?User $actor = null
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $category, $actor) {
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

            if (! $category->delete()) {
                throw new \RuntimeException('Catalog archive was cancelled.');
            }

            MenuLifecycleAudit::record('archived', $menu, $category, $actor);
        });
    }

    public function archiveItem(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        ?User $actor = null
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $actor) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $item->forceFill([
                'status' => 'inactive',
                'availability_status' => 'temporarily_unavailable',
            ])->save();

            if (! $item->delete()) {
                throw new \RuntimeException('Catalog archive was cancelled.');
            }

            MenuLifecycleAudit::record('archived', $menu, $item, $actor);
        });
    }
}
