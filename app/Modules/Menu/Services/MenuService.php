<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Outlet;
use App\Modules\Outlet\Services\OutletLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MenuService
{
    public function __construct(
        private OutletLifecycleService $outlets
    ) {}

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        array $data
    ): Menu {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'type' => [
                'required',
                Rule::in(
                    array_keys(config('digital_menu.menu_types'))
                ),
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $data
        ) {
            $outlet = $this->outlets->lockOutlet(
                $hotel, $outlet
            );

            if (! $outlet->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Outlet must be active.',
                ]);
            }

            $code = strtoupper($data['code']);

            if (
                Menu::withTrashed()
                    ->forHotel($hotel->id)
                    ->forOutlet($outlet->id)
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Menu code already exists.',
                ]);
            }

            $menu = new Menu;

            $menu->forceFill([
                ...$data,
                'hotel_id' => $hotel->id,
                'outlet_id' => $outlet->id,
                'code' => $code,
                'status' => 'draft',
                'published_at' => null,
            ])->save();

            return $menu->fresh();
        });
    }

    public function lockMenu(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ): Menu {
        $this->outlets->lockOutlet($hotel, $outlet);

        return Menu::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->lockForUpdate()
            ->findOrFail($menu->id);
    }

    public function createCategory(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        array $data
    ): MenuCategory {
        $data = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $data
        ) {
            $menu = $this->lockMenu(
                $hotel, $outlet, $menu
            );

            $code = strtoupper($data['code']);

            if (
                $menu->categories()
                    ->withTrashed()
                    ->where('code', $code)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'code' => 'Category code already exists.',
                ]);
            }

            $category = new MenuCategory;

            $category->forceFill([
                ...$data,
                'menu_id' => $menu->id,
                'code' => $code,
                'status' => 'active',
            ])->save();

            return $category->fresh();
        });
    }
}
