<?php

namespace App\Modules\Menu\Policies;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use Illuminate\Support\Facades\Gate;

class MenuScopeAuthorization
{
    public function authorize(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        ?Menu $menu = null,
        ?MenuItem $item = null,
        ?MenuCategory $category = null
    ): void {
        abort_unless(
            $hotel->id !== null &&
            $outlet->id !== null &&
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        if ($menu) {
            abort_unless(
                $menu->id !== null &&
                (int) $menu->hotel_id === (int) $hotel->id &&
                (int) $menu->outlet_id === (int) $outlet->id,
                404
            );
        }

        if ($item) {
            abort_unless(
                $menu &&
                (int) $item->hotel_id === (int) $hotel->id &&
                (int) $item->outlet_id === (int) $outlet->id &&
                (int) $item->menu_id === (int) $menu->id,
                404
            );
        }

        if ($category) {
            abort_unless(
                $menu &&
                (int) $category->menu_id === (int) $menu->id,
                404
            );
        }

        Gate::authorize(
            $permission,
            [$hotel, $outlet]
        );
    }
}
