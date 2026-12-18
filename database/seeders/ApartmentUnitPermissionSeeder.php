<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentUnitPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {

            $definitions = [];

            foreach (config('apartment_units.actions') as $action) {
                $definitions['apartment-units.'.$action] =
                    ucfirst(str_replace('_', ' ', $action))
                    .' apartment units.';
            }

            $this->register($definitions);

            $role = Role::where('scope', 'platform')
                ->whereNull('hotel_id')
                ->where('slug', 'super_admin')
                ->where('status', 'active')
                ->firstOrFail();

            $permissions = Permission::whereIn(
                'slug',
                array_keys($definitions)
            )->pluck('id')->all();

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
