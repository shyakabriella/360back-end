<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MenuVariantService
{
    public function __construct(
        private MenuService $menus,
        private MenuPriceService $prices
    ) {}

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        array $data
    ): MenuItemVariant {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],

            'code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],

            'price' => [
                'required',
                'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/',
            ],

            'is_available' => ['sometimes', 'boolean'],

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
            $hotel, $outlet, $menu, $item, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $item = $menu->items()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            $code = strtoupper($data['code']);

            if (
                $item->variants()->count() >=
                config('digital_menu.maximum_variants_per_item', 30)
            ) {
                throw ValidationException::withMessages([
                    'variant' => 'Maximum variant count reached.',
                ]);
            }

            if (
                $item->variants()
                    ->withTrashed()
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Variant code already exists.',
                ]);
            }

            $variant = new MenuItemVariant;

            $variant->forceFill([
                ...$data,
                'menu_item_id' => $item->id,
                'code' => $code,
                'status' => 'active',
                'is_available' => $data['is_available'] ?? true,
            ])->save();

            return $variant->fresh();
        });
    }
}
