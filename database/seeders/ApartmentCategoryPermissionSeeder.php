<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentCategoryPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = [];
            foreach (config('apartment_categories.actions') as $action) {
                $definitions['apartment-categories.'.$action] = ucfirst($action).' apartment categories.';
            }
            $this->register($definitions);
            $role = Role::where('scope', 'platform')->whereNull('hotel_id')->where('slug', 'super_admin')->firstOrFail();
            $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', array_keys($definitions))->pluck('id')->all());
        });
    }
}
