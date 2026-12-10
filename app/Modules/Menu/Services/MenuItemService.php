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

class MenuItemService
{
    public function __construct(
        private MenuService $menus,
        private MenuPriceService $prices
    ) {}

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        array $data
    ): MenuItem {
        $data = Validator::make($data, [
            'name' => [
                'required', 'string', 'max:150',
            ],

            'code' => [
                'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],

            'category_public_id' => ['required', 'ulid'],

            'station_public_id' => ['required', 'ulid'],

            'description' => [
                'nullable', 'string', 'max:5000',
            ],

            'item_type' => [
                'required',
                Rule::in(config('digital_menu.item_types')),
            ],

            'price' => [
                'required',
                'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/',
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

        ])->validate();

        if (! is_string($data['price']) && ! is_int($data['price'])) {
            throw ValidationException::withMessages([
                'price' => 'Send price as a decimal string.',
            ]);
        }

        $data['price'] = $this->prices->normalize(
            $data['price']
        );

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $category = $menu->categories()
                ->where(
                    'public_id',
                    $data['category_public_id']
                )
                ->where('status', 'active')
                ->firstOrFail();

            $station = $outlet->preparationStations()
                ->where('hotel_id', $hotel->id)
                ->where(
                    'public_id',
                    $data['station_public_id']
                )
                ->where('status', 'active')
                ->firstOrFail();

            if (
                $station->department_id &&
                ! $station->department()->active()->exists()
            ) {
                throw ValidationException::withMessages([
                    'station_public_id' => 'Preparation department is inactive.',
                ]);
            }

            $code = strtoupper($data['code']);

            if (
                $menu->items()
                    ->withTrashed()
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Menu item code already exists.',
                ]);
            }

            unset(
                $data['category_public_id'],
                $data['station_public_id']
            );

            if (! empty($data['is_vegan'])) {
                $data['is_vegetarian'] = true;
            }

            $item = new MenuItem;

            $item->forceFill([
                ...$data,
                'hotel_id' => $hotel->id,
                'outlet_id' => $outlet->id,
                'menu_id' => $menu->id,
                'menu_category_id' => $category->id,
                'preparation_station_id' => $station->id,
                'code' => $code,
                'status' => 'active',
                'availability_status' => 'available',
            ])->save();

            return $item->fresh();
        });
    }
}
