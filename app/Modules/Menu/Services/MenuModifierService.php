<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MenuModifierService
{
    public function __construct(
        private MenuService $menus,
        private MenuModifierRules $rules,
        private MenuPriceService $prices
    ) {}

    public function createGroup(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        array $data
    ): MenuModifierGroup {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'selection_type' => [
                'required', 'in:single,multiple',
            ],
            'minimum_selections' => [
                'required', 'integer', 'min:0', 'max:30',
            ],
            'maximum_selections' => [
                'required', 'integer', 'min:1', 'max:30',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        $this->rules->ensureLimits(
            $data['selection_type'],
            (int) $data['minimum_selections'],
            (int) $data['maximum_selections']
        );

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $code = strtoupper($data['code']);

            if ($menu->modifierGroups()
                ->withTrashed()
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'Modifier group code already exists.',
                ]);
            }

            $group = new MenuModifierGroup;

            $group->forceFill([
                ...$data,
                'menu_id' => $menu->id,
                'code' => $code,
                'status' => 'active',
            ])->save();

            return $group->fresh();
        });
    }

    public function createModifier(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        array $data
    ): MenuModifier {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'additional_price' => [
                'required',
                'regex:/\A[0-9]{1,9}(?:\.[0-9]{1,2})?\z/',
            ],
            'is_available' => ['sometimes', 'boolean'],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        $price = $data['additional_price'];

        if (! is_string($price) && ! is_int($price)) {
            throw ValidationException::withMessages([
                'additional_price' => 'Use a decimal string for the price.',
            ]);
        }

        $data['additional_price'] = in_array(
            (string) $price,
            ['0', '0.0', '0.00'],
            true
        ) ? '0.00' : $this->prices->normalize($price);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $group, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $group = $menu->modifierGroups()
                ->lockForUpdate()
                ->findOrFail($group->id);

            $code = strtoupper($data['code']);

            if ($group->modifiers()
                ->withTrashed()
                ->where('code', $code)
                ->exists()) {
                throw ValidationException::withMessages([
                    'code' => 'Modifier code already exists.',
                ]);
            }

            if ($group->modifiers()->count() >= 30) {
                throw ValidationException::withMessages([
                    'group' => 'Maximum modifier count reached.',
                ]);
            }

            $modifier = new MenuModifier;

            $modifier->forceFill([
                ...$data,
                'menu_modifier_group_id' => $group->id,
                'code' => $code,
                'status' => 'active',
                'is_available' => $data['is_available'] ?? true,
            ])->save();

            return $modifier->fresh();
        });
    }

    public function attachGroup(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuModifierGroup $group
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $group
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $item = $menu->items()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            $group = $menu->modifierGroups()
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($group->id);

            $available = $group->modifiers()
                ->where('status', 'active')
                ->where('is_available', true)
                ->count();

            if ($available < $group->minimum_selections) {
                throw ValidationException::withMessages([
                    'group' => 'Not enough available modifier choices.',
                ]);
            }

            $item->modifierGroups()->syncWithoutDetaching([
                $group->id => [
                    'menu_id' => $menu->id,
                    'sort_order' => 0,
                ],
            ]);
        });
    }

    public function detachGroup(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuModifierGroup $group
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $group
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $item = $menu->items()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            $group = $menu->modifierGroups()
                ->findOrFail($group->id);

            $item->modifierGroups()->detach($group->id);
        });
    }
}
