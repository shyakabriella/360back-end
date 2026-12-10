<?php

namespace App\Modules\Menu\Services;

use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;

class MenuAvailabilityRules
{
    public function isVisible(
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        MenuItem $item
    ): bool {
        return $outlet->id !== null
            && $menu->id !== null
            && $category->id !== null
            && $item->id !== null
            && $outlet->isActive()
            && ! $outlet->trashed()
            && $menu->isPublished()
            && $category->isActive()
            && $item->isActive()
            && (string) $menu->hotel_id
                === (string) $outlet->hotel_id
            && (string) $menu->outlet_id
                === (string) $outlet->id
            && (string) $category->menu_id
                === (string) $menu->id
            && (string) $item->hotel_id
                === (string) $outlet->hotel_id
            && (string) $item->outlet_id
                === (string) $outlet->id
            && (string) $item->menu_id
                === (string) $menu->id
            && (string) $item->menu_category_id
                === (string) $category->id;
    }

    public function canOrder(
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        MenuItem $item,
        OutletPreparationStation $station
    ): bool {
        return $this->isVisible(
            $outlet, $menu, $category, $item
        )
            && $item->isAvailable()
            && $station->status === 'active'
            && ! $station->trashed()
            && $station->id !== null
            && (string) $station->hotel_id
                === (string) $item->hotel_id
            && (string) $station->outlet_id
                === (string) $item->outlet_id
            && (string) $station->id
                === (string) $item->preparation_station_id;
    }

    public function canOrderVariant(
        MenuItem $item,
        MenuItemVariant $variant
    ): bool {
        return $item->id !== null
            && $item->isAvailable()
            && $variant->isAvailable()
            && (string) $variant->menu_item_id
                === (string) $item->id;
    }
}
