<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuItemLifecycleService
{
    public function __construct(
        private MenuService $menus
    ) {}

    public function lockItem(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ): MenuItem {
        $menu = $this->menus->lockMenu(
            $hotel, $outlet, $menu
        );

        return $menu->items()
            ->where('hotel_id', $hotel->id)
            ->where('outlet_id', $outlet->id)
            ->lockForUpdate()
            ->findOrFail($item->id);
    }

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        array $data
    ): MenuItem {
        $data = Validator::make($data, [
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
            'item_type' => [
                'sometimes',
                Rule::in(config('digital_menu.item_types')),
            ],
            'status' => [
                'sometimes', 'in:active,inactive',
            ],
            'is_featured' => ['sometimes', 'boolean'],
            'is_vegetarian' => ['sometimes', 'boolean'],
            'is_vegan' => ['sometimes', 'boolean'],
            'contains_alcohol' => ['sometimes', 'boolean'],
            'allergens' => ['nullable', 'array', 'max:14'],
            'allergens.*' => [
                'required',
                'distinct',
                Rule::in(config('digital_menu.allergens')),
            ],
            'preparation_minutes' => [
                'nullable', 'integer', 'min:1', 'max:240',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
            'category_public_id' => ['sometimes', 'required', 'ulid'],
            'station_public_id' => ['sometimes', 'required', 'ulid'],
            'price' => ['prohibited'],
            'availability_status' => ['prohibited'],
        ])->validate();

        unset($data['price'], $data['availability_status']);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $data
        ) {
            $item = $this->lockItem(
                $hotel, $outlet, $menu, $item
            );

            if (isset($data['category_public_id'])) {
                $item->category()->associate($menu->categories()
                    ->where('status', 'active')
                    ->where('public_id', $data['category_public_id'])
                    ->firstOrFail());
            }

            if (isset($data['station_public_id'])) {
                $station = $outlet->preparationStations()
                    ->where('hotel_id', $hotel->id)
                    ->where('status', 'active')
                    ->where('public_id', $data['station_public_id'])
                    ->firstOrFail();

                if ($station->department_id && ! $station->department()->active()->exists()) {
                    throw ValidationException::withMessages([
                        'station_public_id' => 'Preparation department is inactive.',
                    ]);
                }

                $item->preparationStation()->associate($station);
            }

            unset($data['category_public_id'], $data['station_public_id']);

            $vegan = $data['is_vegan'] ?? $item->is_vegan;

            if ($vegan) {
                $data['is_vegetarian'] = true;
            }

            $item->forceFill($data)->save();

            return $item->fresh();
        });
    }

    public function changeAvailability(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        string $status
    ): MenuItem {
        Validator::make([
            'availability_status' => $status,
        ], [
            'availability_status' => [
                'required',
                Rule::in(config('digital_menu.availability_statuses')),
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $status
        ) {
            $item = $this->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $item->forceFill([
                'availability_status' => $status,
            ])->save();

            return $item->fresh();
        });
    }
}
