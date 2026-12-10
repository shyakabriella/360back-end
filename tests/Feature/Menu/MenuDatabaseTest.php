<?php

namespace Tests\Feature\Menu;

use App\Models\MenuItem;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class MenuDatabaseTest extends TestCase
{
    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new \RuntimeException(
                'Only isolated SQLite memory is permitted.'
            );
        }

        DB::purge('sqlite');

        DB::statement('PRAGMA foreign_keys = ON');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
        });

        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hotel_id');

            $table->unique(['hotel_id', 'id']);
        });

        Schema::create(
            'outlet_preparation_stations',
            function (Blueprint $table) {
                $table->id();
            }
        );

        foreach ([
            'menus',
            'menu_categories',
            'menu_items',
            'menu_item_variants',
            'menu_price_histories',
            'menu_modifier_groups',
            'menu_modifiers',
        ] as $table) {
            $files = glob(
                database_path(
                    "migrations/*_create_{$table}_table.php"
                )
            );

            $this->assertCount(1, $files);

            $migration = require $files[0];

            $migration->up();

            $this->migrations[] = $migration;
        }

        $files = glob(
            database_path(
                'migrations/*_create_menu_item_images_table.php'
            )
        );

        $this->assertCount(1, $files);

        $migration = require $files[0];

        $migration->up();

        $this->migrations[] = $migration;

        $files = glob(
            database_path(
                'migrations/*_add_translations_to_menu_tables.php'
            )
        );

        $this->assertCount(1, $files);

        $migration = require $files[0];

        $migration->up();

        $this->migrations[] = $migration;

        $files = glob(
            database_path(
                'migrations/*_create_menu_option_price_histories_table.php'
            )
        );

        $this->assertCount(1, $files);

        $migration = require $files[0];

        $migration->up();

        $this->migrations[] = $migration;

        $this->createFixtures();
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');

        parent::tearDown();
    }

    private function createFixtures(): void
    {
        DB::table('hotels')->insert(['id' => 1]);

        DB::table('users')->insert(['id' => 1]);

        DB::table('outlets')->insert([
            'id' => 1,
            'hotel_id' => 1,
        ]);

        DB::table('outlet_preparation_stations')
            ->insert(['id' => 1]);

        foreach ([1, 2] as $id) {
            DB::table('menus')->insert([
                'id' => $id,
                'public_id' => (string) Str::ulid(),
                'hotel_id' => 1,
                'outlet_id' => 1,
                'name' => 'Menu '.$id,
                'code' => 'MENU'.$id,
            ]);

            DB::table('menu_categories')->insert([
                'id' => $id,
                'public_id' => (string) Str::ulid(),
                'menu_id' => $id,
                'name' => 'Food',
                'code' => 'FOOD',
            ]);

            DB::table('menu_modifier_groups')->insert([
                'id' => $id,
                'public_id' => (string) Str::ulid(),
                'menu_id' => $id,
                'name' => 'Extras',
                'code' => 'EXTRAS',
            ]);
        }

        DB::table('menu_items')->insert([
            'id' => 1,
            'public_id' => (string) Str::ulid(),
            'hotel_id' => 1,
            'outlet_id' => 1,
            'menu_id' => 1,
            'menu_category_id' => 1,
            'preparation_station_id' => 1,
            'name' => 'Chicken Burger',
            'code' => 'BURGER',
            'item_type' => 'food',
            'price' => '8000.00',
        ]);
    }

    public function test_all_eight_menu_tables_exist(): void
    {
        foreach ([
            'menus',
            'menu_categories',
            'menu_items',
            'menu_item_variants',
            'menu_price_histories',
            'menu_modifier_groups',
            'menu_modifiers',
            'menu_item_modifier_groups',
        ] as $table) {
            $this->assertTrue(
                Schema::hasTable($table)
            );
        }
    }

    public function test_modifier_can_be_persisted(): void
    {
        DB::table('menu_modifiers')->insert([
            'public_id' => (string) Str::ulid(),
            'menu_modifier_group_id' => 1,
            'name' => 'Extra Cheese',
            'code' => 'CHEESE',
            'additional_price' => '1000.00',
        ]);

        $this->assertDatabaseHas('menu_modifiers', [
            'code' => 'CHEESE',
        ]);
    }

    public function test_valid_modifier_group_assignment(): void
    {
        DB::table('menu_item_modifier_groups')->insert([
            'menu_id' => 1,
            'menu_item_id' => 1,
            'menu_modifier_group_id' => 1,
        ]);

        $this->assertDatabaseHas(
            'menu_item_modifier_groups',
            [
                'menu_item_id' => 1,
                'menu_modifier_group_id' => 1,
            ]
        );
    }

    public function test_cross_menu_modifier_group_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('menu_item_modifier_groups')->insert([
            'menu_id' => 1,
            'menu_item_id' => 1,
            'menu_modifier_group_id' => 2,
        ]);
    }

    public function test_duplicate_group_assignment_is_rejected(): void
    {
        $data = [
            'menu_id' => 1,
            'menu_item_id' => 1,
            'menu_modifier_group_id' => 1,
        ];

        DB::table('menu_item_modifier_groups')->insert($data);

        $this->expectException(QueryException::class);

        DB::table('menu_item_modifier_groups')->insert($data);
    }

    public function test_price_history_can_be_persisted(): void
    {
        DB::table('menu_price_histories')->insert([
            'menu_item_id' => 1,
            'changed_by' => 1,
            'previous_price' => '8000.00',
            'new_price' => '8500.00',
            'currency' => 'RWF',
            'reason' => 'Ingredient cost adjustment',
        ]);

        $this->assertDatabaseHas('menu_price_histories', [
            'menu_item_id' => 1,
            'currency' => 'RWF',
        ]);
    }

    public function test_menu_migrations_can_be_rolled_back(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }

        foreach ([
            'menus',
            'menu_categories',
            'menu_items',
            'menu_item_variants',
            'menu_price_histories',
            'menu_modifier_groups',
            'menu_modifiers',
            'menu_item_modifier_groups',
        ] as $table) {
            $this->assertFalse(
                Schema::hasTable($table)
            );
        }
    }

    public function test_menu_image_can_be_persisted(): void
    {
        DB::table('menu_item_images')->insert([
            'public_id' => (string) Str::ulid(),
            'menu_item_id' => 1,
            'storage_path' => 'menu-images/test.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 20000,
            'width' => 800,
            'height' => 600,
            'is_primary' => true,
        ]);

        $this->assertDatabaseHas('menu_item_images', [
            'menu_item_id' => 1,
            'storage_path' => 'menu-images/test.jpg',
        ]);
    }

    public function test_image_with_unknown_item_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('menu_item_images')->insert([
            'public_id' => (string) Str::ulid(),
            'menu_item_id' => 999,
            'storage_path' => 'menu-images/invalid.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 20000,
            'width' => 800,
            'height' => 600,
        ]);
    }

    public function test_translation_can_be_persisted(): void
    {
        $item = MenuItem::findOrFail(1);

        $item->forceFill([
            'translations' => [
                'rw' => [
                    'name' => 'Inkoko',
                ],
            ],
        ])->save();

        $item->refresh();

        $this->assertSame(
            'Inkoko',
            $item->translations['rw']['name']
        );
    }

    public function test_new_content_schema_rolls_back(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }

        $this->assertFalse(
            Schema::hasTable('menu_item_images')
        );
    }

    public function test_option_price_history_table_exists(): void
    {
        $this->assertTrue(
            Schema::hasTable('menu_option_price_histories')
        );
    }

    public function test_variant_price_history_can_be_persisted(): void
    {
        $variantId = DB::table('menu_item_variants')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'menu_item_id' => 1,
            'name' => 'Large',
            'code' => 'LARGE',
            'price' => '10000.00',
        ]);

        DB::table('menu_option_price_histories')->insert([
            'menu_id' => 1,
            'menu_item_variant_id' => $variantId,
            'changed_by' => 1,
            'option_type' => 'variant',
            'previous_price' => '9000.00',
            'new_price' => '10000.00',
            'currency' => 'RWF',
            'reason' => 'Approved price adjustment',
        ]);

        $this->assertDatabaseHas('menu_option_price_histories', [
            'menu_item_variant_id' => $variantId,
            'option_type' => 'variant',
        ]);
    }

    public function test_modifier_price_history_can_be_persisted(): void
    {
        $modifierId = DB::table('menu_modifiers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'menu_modifier_group_id' => 1,
            'name' => 'Extra Cheese',
            'code' => 'CHEESE',
            'additional_price' => '1000.00',
        ]);

        DB::table('menu_option_price_histories')->insert([
            'menu_id' => 1,
            'menu_modifier_id' => $modifierId,
            'changed_by' => 1,
            'option_type' => 'modifier',
            'previous_price' => '500.00',
            'new_price' => '1000.00',
            'currency' => 'RWF',
            'reason' => 'Approved extra price adjustment',
        ]);

        $this->assertDatabaseHas('menu_option_price_histories', [
            'menu_modifier_id' => $modifierId,
            'option_type' => 'modifier',
        ]);
    }

    public function test_option_price_history_rejects_unknown_variant(): void
    {
        $this->expectException(QueryException::class);

        DB::table('menu_option_price_histories')->insert([
            'menu_id' => 1,
            'menu_item_variant_id' => 999,
            'option_type' => 'variant',
            'previous_price' => '1000.00',
            'new_price' => '2000.00',
            'currency' => 'RWF',
            'reason' => 'Test invalid reference',
        ]);
    }

    public function test_option_price_history_migration_rolls_back(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }

        $this->assertFalse(
            Schema::hasTable('menu_option_price_histories')
        );
    }
}
