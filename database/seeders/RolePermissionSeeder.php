<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        if (! method_exists(Role::class, 'permissions')
            || ! Schema::hasColumns('role_permissions', ['role_id', 'permission_id'])) {
            throw new RuntimeException('Install the canonical Module 01 Role model and RBAC pivot before seeding role permissions.');
        }

        $known = array_keys(PermissionSeeder::baselineDefinitions());
        $operations = array_values(array_filter($known, fn (string $permission) => str_starts_with($permission, 'departments.')
            || str_starts_with($permission, 'outlets.') || str_starts_with($permission, 'tables.')
            || $permission === 'department-templates.view'
            || preg_match('/^settings\.(defaults|general|restaurant|kitchen|bar|notifications|branding|billing)\./', $permission)));
        $outletStaff = ['hotels.view', 'outlets.view', 'outlets.areas.view', 'outlets.hours.view', 'tables.view'];

        $management = [
            'hotels.view', 'hotels.update', 'hotels.settings.view', 'hotels.settings.update',
            'hotels.members.view', 'hotels.members.assign', 'hotels.members.remove',
            'roles.view', 'roles.assign', 'permissions.view',
        ];

        $grants = [
            'super_admin' => $known,
            'platform_support' => ['organizations.view', 'hotels.view'],
            'hotel_owner' => array_values(array_diff($known, ['organizations.create', 'organizations.activate', 'organizations.suspend'])),
            'general_manager' => [...$management, ...$operations],
            'restaurant_manager' => [...$outletStaff, 'outlets.open', 'outlets.close', 'tables.status.update'],
            'restaurant_supervisor' => $outletStaff,
            'bar_manager' => $outletStaff,
            'waiter' => $outletStaff,
            'operations_manager' => ['hotels.view', 'hotels.settings.view', 'hotels.settings.update', 'settings.general.view', 'settings.general.update', 'settings.billing.view', 'settings.billing.update'],
        ];

        DB::transaction(function () use ($grants, $known): void {
            $permissions = Permission::query()->whereIn('slug', $known)->pluck('id', 'slug');

            if ($permissions->count() !== count($known)) {
                throw new RuntimeException('Run PermissionSeeder before seeding canonical role grants.');
            }

            foreach (RoleSeeder::definitions() as $slug => [, $scope]) {
                $role = Role::query()->where('slug', $slug)->where('scope', $scope)
                    ->whereNull('hotel_id')->lockForUpdate()->firstOrFail();

                // Module 01 documents property-profile read access for the remaining staff templates.
                $approved = $grants[$slug] ?? ['hotels.view'];
                $role->permissions()->syncWithoutDetaching($permissions->only($approved)->values()->all());
            }
        }, 3);
    }
}
