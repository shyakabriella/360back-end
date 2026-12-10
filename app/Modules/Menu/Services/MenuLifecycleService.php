<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuLifecycleService
{
    public function __construct(
        private MenuService $menus
    ) {}

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        array $data
    ): Menu {
        $data = Validator::make($data, [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => [
                'sometimes',
                Rule::in(array_keys(config('digital_menu.menu_types'))),
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $menu->forceFill($data)->save();

            return $menu->fresh();
        });
    }

    public function publish(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ): Menu {
        return DB::transaction(function () use (
            $hotel, $outlet, $menu
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $outlet = $menu->outlet()->firstOrFail();

            if (! $outlet->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Outlet must be active.',
                ]);
            }

            $items = $menu->items()
                ->where('status', 'active')
                ->with(['category', 'preparationStation'])
                ->get();

            $valid = $items->filter(function ($item) use (
                $hotel, $outlet, $menu
            ) {
                $category = $item->category;
                $station = $item->preparationStation;

                return $category
                    && $category->isActive()
                    && (int) $category->menu_id === (int) $menu->id
                    && $station
                    && $station->status === 'active'
                    && (int) $station->hotel_id === (int) $hotel->id
                    && (int) $station->outlet_id === (int) $outlet->id
                    && (
                        ! $station->department_id ||
                        $station->department()->active()->exists()
                    );
            });

            if ($valid->isEmpty()) {
                throw ValidationException::withMessages([
                    'menu' => 'Menu must contain an eligible active item.',
                ]);
            }

            if ($menu->isPublished()) {
                return $menu;
            }

            $menu->forceFill([
                'status' => 'published',
                'published_at' => now(),
            ])->save();

            return $menu->fresh();
        });
    }

    public function unpublish(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ): Menu {
        return DB::transaction(function () use (
            $hotel, $outlet, $menu
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $menu->forceFill([
                'status' => 'inactive',
                'published_at' => null,
            ])->save();

            return $menu->fresh();
        });
    }
}
