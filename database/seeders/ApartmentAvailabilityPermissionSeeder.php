<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentAvailabilityPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = [
                'apartment-availability.view' => 'View apartment availability and calendars.',

                'apartment-availability.create' => 'Create apartment availability blocks.',

                'apartment-availability.update' => 'Update apartment availability blocks.',

                'apartment-availability.cancel' => 'Cancel apartment availability blocks.',

                'apartment-availability.history' => 'View apartment availability history.',
            ];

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
                    'Availability permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
