<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MenuCategoryService
{
    public function __construct(
        private MenuService $menus
    ) {}

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        array $data
    ): MenuCategory {
        $data = Validator::make($data, [
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
            'status' => [
                'sometimes', 'in:active,inactive',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $category, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $category = $menu->categories()
                ->lockForUpdate()
                ->findOrFail($category->id);

            $category->forceFill($data)->save();

            return $category->fresh();
        });
    }
}
