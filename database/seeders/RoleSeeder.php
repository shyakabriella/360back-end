<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class RoleSeeder extends Seeder
{
    /** @return array<string, array{string, string, string}> */
    public static function definitions(): array
    {
        return [
            'super_admin' => ['Super Admin', 'platform', 'Administers the platform and manages tenant lifecycle.'],
            'platform_support' => ['Platform Support', 'platform', 'Provides read-only support for tenant profiles.'],
            'hotel_owner' => ['Hotel Owner', 'organization', 'Manages an organization and its properties.'],
            'general_manager' => ['General Manager', 'hotel', 'Manages property profiles, operations and staff.'],
            'operations_manager' => ['Operations Manager', 'hotel', 'Oversees property operations and settings.'],
            'department_manager' => ['Department Manager', 'hotel', 'Oversees an assigned operational department.'],
            'food_beverage_manager' => ['Food & Beverage Manager', 'hotel', 'Oversees food and beverage service.'],
            'restaurant_manager' => ['Restaurant Manager', 'hotel', 'Manages restaurant operations.'],
            'restaurant_supervisor' => ['Restaurant Supervisor', 'hotel', 'Supervises restaurant shifts.'],
            'waiter' => ['Waiter', 'hotel', 'Provides table service.'],
            'head_chef' => ['Head Chef', 'hotel', 'Leads kitchen operations.'],
            'chef' => ['Chef', 'hotel', 'Prepares food orders.'],
            'kitchen_assistant' => ['Kitchen Assistant', 'hotel', 'Assists with food preparation.'],
            'bar_manager' => ['Bar Manager', 'hotel', 'Manages bar operations.'],
            'bartender' => ['Bartender', 'hotel', 'Prepares and serves beverages.'],
            'cashier' => ['Cashier', 'hotel', 'Handles customer checkout.'],
            'procurement_manager' => ['Procurement Manager', 'hotel', 'Leads purchasing operations.'],
            'procurement_officer' => ['Procurement Officer', 'hotel', 'Processes purchasing requests.'],
            'inventory_manager' => ['Inventory Manager', 'hotel', 'Oversees stock management.'],
            'storekeeper' => ['Storekeeper', 'hotel', 'Tracks stock movements.'],
            'finance_manager' => ['Finance Manager', 'hotel', 'Leads hotel financial operations.'],
            'accountant' => ['Accountant', 'hotel', 'Maintains hotel accounts.'],
            'internal_auditor' => ['Internal Auditor', 'hotel', 'Reviews internal controls.'],
            'hr_manager' => ['HR Manager', 'hotel', 'Leads human resources operations.'],
            'hr_officer' => ['HR Officer', 'hotel', 'Supports personnel administration.'],
            'payroll_officer' => ['Payroll Officer', 'hotel', 'Processes employee payroll.'],
            'employee' => ['Employee', 'hotel', 'Works at an assigned property.'],
        ];

    }

    public function run(): void
    {
        if (! method_exists(Role::class, 'assignments')
            || ! Schema::hasColumns('roles', ['public_id', 'slug', 'name', 'scope', 'hotel_id', 'description', 'status'])) {
            throw new RuntimeException('Install the canonical Module 01 Role model and apply its RBAC migration before seeding roles.');
        }

        $roles = self::definitions();
        $created = DB::transaction(function () use ($roles): int {
            $created = 0;

            foreach ($roles as $slug => [$name, $scope, $description]) {
                $role = Role::query()->firstOrCreate(['slug' => $slug, 'hotel_id' => null], [
                    'name' => $name, 'scope' => $scope, 'description' => $description, 'status' => 'active',
                ]);

                if ($role->scope !== $scope) {
                    throw new RuntimeException("Canonical role {$slug} has an unexpected scope.");
                }

                $created += (int) $role->wasRecentlyCreated;
            }

            return $created;
        }, 3);

        $existing = count($roles) - $created;
        $this->command?->info("Roles created: {$created}. Already existing: {$existing}.");
    }
}
