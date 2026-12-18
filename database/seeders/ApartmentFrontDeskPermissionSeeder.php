<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;

class ApartmentFrontDeskPermissionSeeder extends PermissionSeeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = ['front-desk.view' => 'Front desk view.', 'front-desk.check_in' => 'Front desk check_in.', 'front-desk.check_out' => 'Front desk check_out.', 'front-desk.identity' => 'Front desk identity.', 'front-desk.early' => 'Front desk early.', 'front-desk.late' => 'Front desk late.', 'front-desk.transfer' => 'Front desk transfer.', 'front-desk.extend' => 'Front desk extend.', 'front-desk.guests' => 'Front desk guests.', 'front-desk.charge' => 'Front desk charge.', 'front-desk.clean' => 'Front desk clean.', 'front-desk.history' => 'Front desk history.', 'front-desk.exception' => 'Front desk exception.'];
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
                    'FrontDesk permission registration failed.'
                );
            }

            $role->permissions()->syncWithoutDetaching(
                $permissions
            );
        });
    }
}
