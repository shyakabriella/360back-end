<?php

namespace Database\Seeders;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\HotelMembership;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        self::requireHotelManagement();

        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
            ApartmentCategoryPermissionSeeder::class,
            ApartmentUnitPermissionSeeder::class,
            ApartmentAvailabilityPermissionSeeder::class,
            ApartmentPricingPermissionSeeder::class,
            ApartmentAmenityPermissionSeeder::class,
            ApartmentMaintenancePermissionSeeder::class,
            ApartmentReservationPermissionSeeder::class,
            ApartmentFrontDeskPermissionSeeder::class,
            DepartmentSeeder::class,
            UserSeeder::class,
        ]);
    }

    public static function requireHotelManagement(): void
    {
        foreach ([
            Hotel::class, HotelMembership::class, Organization::class, OrganizationMembership::class,
            UserRole::class, TenantAccess::class, ModuleOneAudit::class,
        ] as $dependency) {
            if (! class_exists($dependency)) {
                throw new RuntimeException("Install canonical Module 01 Hotel Management before seeding. Missing {$dependency}.");
            }
        }

        if (! method_exists(Role::class, 'assignments')
            || ! method_exists(Role::class, 'permissions')
            || ! Schema::hasTable('module_one_audits')
            || ! Schema::hasColumns('roles', ['public_id', 'slug', 'scope', 'hotel_id'])
            || ! Schema::hasColumns('permissions', ['slug', 'description'])
            || ! Schema::hasColumns('role_permissions', ['role_id', 'permission_id'])
            || ! Schema::hasColumns('user_roles', ['user_id', 'role_id', 'organization_id', 'hotel_id'])) {
            throw new RuntimeException('Install the canonical Module 01 models and apply its tenant and scoped RBAC migrations before seeding.');
        }
    }
}
