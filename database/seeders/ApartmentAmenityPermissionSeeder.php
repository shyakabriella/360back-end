<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentAmenityPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = ['apartment-amenities.view' => 'Apartment amenities view.', 'apartment-amenities.create' => 'Apartment amenities create.', 'apartment-amenities.update' => 'Apartment amenities update.', 'apartment-amenities.activate' => 'Apartment amenities activate.', 'apartment-amenities.deactivate' => 'Apartment amenities deactivate.', 'apartment-amenities.assign' => 'Apartment amenities assign.', 'apartment-amenities.categories' => 'Apartment amenities categories.', 'apartment-amenities.history' => 'Apartment amenities history.'];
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
                    'Amenity permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
