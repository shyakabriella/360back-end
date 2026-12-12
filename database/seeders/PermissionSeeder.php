<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PermissionSeeder extends Seeder
{
    public const array GROUPS = [
        'organizations' => ['create', 'view', 'update', 'activate', 'suspend'],
        'organizations.members' => ['view', 'assign', 'remove'],
        'hotels' => ['create', 'view', 'update', 'activate', 'suspend', 'delete', 'restore'],
        'hotels.settings' => ['view', 'update'],
        'hotels.members' => ['view', 'assign', 'remove'],
        'roles' => ['view', 'create', 'update', 'assign'],
        'permissions' => ['view', 'assign'],
    ];

    public static function baselineDefinitions(): array
    {
        $definitions = [];
        foreach (self::GROUPS as $resource => $actions) {
            foreach ($actions as $action) {
                $definitions["{$resource}.{$action}"] = ucfirst($action).' '.str_replace('.', ' ', $resource).'.';
            }
        }
        foreach (['department_permissions', 'settings_permissions', 'outlet_permissions', 'table_permissions'] as $registry) {
            $definitions += config($registry, []);
        }

        return $definitions;
    }

    public static function definitions(): array
    {
        $definitions = self::baselineDefinitions();

        foreach ([
            'qr_code_permissions', 'customer_session_permissions', 'menu_permissions',
            'service_request_permissions', 'waiter_assignment_permissions', 'order_permissions',
            'kitchen_permissions', 'bar_permissions', 'bar_additional_permissions',
        ] as $registry) {
            $definitions += config($registry, []);
        }

        return $definitions;
    }

    public function run(): void
    {
        DB::transaction(function (): void {
            $this->register(self::definitions());
            $this->call([
                NotificationPermissionSeeder::class,
                ServiceTimePermissionSeeder::class,
                CashierPermissionSeeder::class,
            ]);
        }, 3);
    }

    /** @param array<string, string> $definitions */
    protected function register(array $definitions): void
    {
        if (! Schema::hasColumns('permissions', ['slug', 'description'])) {
            throw new RuntimeException('Apply the canonical Module 01 RBAC migration before registering permissions.');
        }

        $created = DB::transaction(function () use ($definitions): int {
            $created = 0;

            foreach ($definitions as $slug => $description) {
                $permission = Permission::query()->firstOrCreate(['slug' => $slug], ['description' => $description]);
                $created += (int) $permission->wasRecentlyCreated;
            }

            return $created;
        }, 3);

        $existing = count($definitions) - $created;
        $this->command?->info("Permissions created: {$created}. Already existing: {$existing}.");
    }
}
