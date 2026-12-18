<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentReservationPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = ['apartment-reservations.view' => 'Apartment reservations view.', 'apartment-reservations.create' => 'Apartment reservations create.', 'apartment-reservations.update' => 'Apartment reservations update.', 'apartment-reservations.confirm' => 'Apartment reservations confirm.', 'apartment-reservations.cancel' => 'Apartment reservations cancel.', 'apartment-reservations.no_show' => 'Apartment reservations no_show.', 'apartment-reservations.override' => 'Apartment reservations override.', 'apartment-reservations.history' => 'Apartment reservations history.'];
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
                    'Reservation permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
