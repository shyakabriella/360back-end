<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentPricingPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = ['apartment-pricing.view' => 'Apartment pricing view.', 'apartment-pricing.create' => 'Apartment pricing create.', 'apartment-pricing.update' => 'Apartment pricing update.', 'apartment-pricing.activate' => 'Apartment pricing activate.', 'apartment-pricing.deactivate' => 'Apartment pricing deactivate.', 'apartment-pricing.calculate' => 'Apartment pricing calculate.', 'apartment-pricing.history' => 'Apartment pricing history.'];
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
                    'Pricing permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
