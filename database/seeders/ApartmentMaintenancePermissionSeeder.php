<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentMaintenancePermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = ['apartment-maintenance.view' => 'Apartment maintenance view.', 'apartment-maintenance.create' => 'Apartment maintenance create.', 'apartment-maintenance.update' => 'Apartment maintenance update.', 'apartment-maintenance.status' => 'Apartment maintenance status.', 'apartment-maintenance.history' => 'Apartment maintenance history.', 'apartment-maintenance.attach' => 'Apartment maintenance attach.'];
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

            if (count($permissions) !== count($definitions)) {
                throw new \RuntimeException(
                    'Maintenance permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
