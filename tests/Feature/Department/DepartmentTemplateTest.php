<?php

namespace Tests\Feature\Department;

use App\Models\DepartmentTemplate;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DepartmentTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' ||
            config('database.connections.sqlite.url')
        ) {
            throw new \RuntimeException(
                'Department tests require isolated SQLite memory.'
            );
        }

        DB::purge('sqlite');

        $migration = require database_path(
            'migrations/2026_12_10_161912_create_department_templates_table.php'
        );

        $migration->up();
    }

    public function test_all_default_templates_are_seeded(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseCount(
            'department_templates',
            16
        );
    }

    public function test_seeder_does_not_create_duplicates(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseCount(
            'department_templates',
            16
        );
    }

    public function test_restaurant_template_exists(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseHas('department_templates', [
            'code' => 'RES',
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
    }

    public function test_kitchen_template_exists(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseHas('department_templates', [
            'code' => 'KIT',
            'name' => 'Kitchen',
        ]);
    }

    public function test_bar_template_exists(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseHas('department_templates', [
            'code' => 'BAR',
            'name' => 'Bar',
        ]);
    }

    public function test_hr_template_exists(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseHas('department_templates', [
            'code' => 'HR',
            'name' => 'Human Resources',
        ]);
    }

    public function test_default_templates_are_active(): void
    {
        $this->seed(DepartmentSeeder::class);

        $this->assertSame(
            16,
            DepartmentTemplate::where('is_active', true)->count()
        );
    }

    public function test_existing_template_configuration_is_preserved(): void
    {
        $this->seed(DepartmentSeeder::class);

        DepartmentTemplate::where('code', 'RES')->update([
            'description' => 'Updated restaurant description',
        ]);

        $this->seed(DepartmentSeeder::class);

        $this->assertDatabaseHas('department_templates', [
            'code' => 'RES',
            'description' => 'Updated restaurant description',
        ]);
    }

    public function test_department_permissions_are_defined(): void
    {
        $permissions = config('department_permissions');

        $this->assertCount(13, $permissions);

        $this->assertArrayHasKey(
            'departments.create',
            $permissions
        );

        $this->assertArrayHasKey(
            'departments.members.assign',
            $permissions
        );

        $this->assertArrayHasKey(
            'departments.managers.assign',
            $permissions
        );
    }
}
