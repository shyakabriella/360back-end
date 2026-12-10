<?php

namespace Tests\Feature\Menu;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemImage;
use App\Models\MenuItemVariant;
use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Menu\Services\MenuArchiveService;
use App\Modules\Menu\Services\MenuImageService;
use App\Modules\Menu\Services\MenuItemLifecycleService;
use App\Modules\Menu\Services\MenuLifecycleService;
use App\Modules\Menu\Services\MenuModifierRules;
use App\Modules\Menu\Services\MenuModifierService;
use App\Modules\Menu\Services\MenuOptionUpdateService;
use App\Modules\Menu\Services\MenuPriceChangeService;
use App\Modules\Menu\Services\MenuTranslationService;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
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

            $table->string('status')->default('active');
            $table->softDeletes();
            $table->unique(['hotel_id', 'id']);
        });

        Schema::create(
            'outlet_preparation_stations',
            function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('hotel_id');
                $table->unsignedBigInteger('outlet_id');
                $table->ulid('public_id')->nullable();
                $table->unsignedBigInteger('department_id')->nullable();
                $table->string('status')->default('active');
                $table->softDeletes();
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

        $files = glob(database_path('migrations/*_enforce_menu_record_ownership.php'));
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
            ->insert(['id' => 1, 'hotel_id' => 1, 'outlet_id' => 1]);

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

    public function test_all_translatable_records_round_trip_supported_languages(): void
    {
        [$variant, $modifier] = $this->createOptions();
        $menu = Menu::findOrFail(1);
        $item = MenuItem::findOrFail(1);

        $translations = app(MenuTranslationService::class);
        $names = ['en' => 'Chicken', 'fr' => 'Poulet', 'rw' => 'Inkoko', 'sw' => 'Kuku'];

        foreach ([$menu, $item->category, $item, $variant, $modifier->group, $modifier] as $record) {
            $original = $record->getAttributes();
            $this->assertSame($original['name'], $translations->localized($record, 'name', 'sw'));
            $record->forceFill([
                'translations' => array_map(fn (string $name): array => ['name' => $name], $names),
            ])->save();

            $record->refresh();
            foreach ($names as $language => $name) {
                $this->assertSame($name, $translations->localized($record, 'name', $language));
            }
            $this->assertSame(
                array_intersect_key($original, array_flip(['id', 'public_id', 'hotel_id', 'outlet_id', 'price', 'additional_price'])),
                array_intersect_key($record->getAttributes(), array_flip(['id', 'public_id', 'hotel_id', 'outlet_id', 'price', 'additional_price']))
            );
        }
    }

    public function test_all_menu_migrations_can_be_reapplied(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }
        foreach ($this->migrations as $migration) {
            $migration->up();
        }

        $this->assertTrue(Schema::hasTable('menu_option_price_histories'));
        $this->assertTrue(Schema::hasTable('menu_item_images'));
        $this->assertTrue(Schema::hasColumn('menu_modifiers', 'translations'));
    }

    public function test_preparation_station_must_belong_to_the_item_outlet(): void
    {
        DB::table('outlets')->insert(['id' => 2, 'hotel_id' => 1]);
        DB::table('outlet_preparation_stations')->insert(['id' => 2, 'hotel_id' => 1, 'outlet_id' => 2]);

        $this->expectException(QueryException::class);
        DB::table('menu_items')->where('id', 1)->update(['preparation_station_id' => 2]);
    }

    #[DataProvider('invalidOptionHistoryReferences')]
    public function test_option_history_rejects_wrong_menu_or_option_type(array $overrides): void
    {
        $this->createOptions();

        $this->expectException(QueryException::class);
        DB::table('menu_option_price_histories')->insert(array_replace([
            'menu_id' => 1,
            'menu_item_variant_id' => 1,
            'option_type' => 'variant',
            'previous_price' => '8000.00',
            'new_price' => '9000.00',
            'currency' => 'RWF',
            'reason' => 'Test invalid reference',
        ], $overrides));
    }

    public static function invalidOptionHistoryReferences(): array
    {
        return [
            'variant from another menu' => [['menu_id' => 2]],
            'modifier from another menu' => [[
                'menu_id' => 2, 'menu_item_variant_id' => null, 'menu_modifier_id' => 1, 'option_type' => 'modifier',
            ]],
            'both options' => [['menu_modifier_id' => 1]],
            'no option' => [['menu_item_variant_id' => null]],
            'wrong option type' => [['option_type' => 'modifier']],
        ];
    }

    public function test_image_upload_primary_replacement_and_commit_cleanup(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        $disk = Storage::fake('local');
        $images = app(MenuImageService::class);

        $first = $images->upload($hotel, $outlet, $menu, $item, UploadedFile::fake()->image('first.png', 32, 24));
        $second = $images->upload($hotel, $outlet, $menu, $item, UploadedFile::fake()->image('second.jpg', 32, 24));

        $this->assertTrue(Str::isUlid($first->public_id));
        $this->assertSame($first->public_id, $first->getRouteKey());
        $this->assertSame($item->id, $first->menuItem->id);
        $this->assertArrayNotHasKey('storage_path', $first->toArray());
        $disk->assertExists([$first->storage_path, $second->storage_path]);
        $this->assertTrue($images->setPrimary($hotel, $outlet, $menu, $item, $first)->is_primary);

        DB::transaction(function () use ($images, $hotel, $outlet, $menu, $item, $first, $disk): void {
            $images->remove($hotel, $outlet, $menu, $item, $first);
            $disk->assertExists($first->storage_path);
        });

        $disk->assertMissing($first->storage_path);
        $this->assertTrue($second->refresh()->is_primary);
        $this->assertSame(1, $item->images()->count());
    }

    public function test_catalog_publication_archiving_and_option_status(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        [$variant, $modifier] = $this->createOptions();
        $group = MenuModifierGroup::findOrFail(1);
        $groups = app(MenuModifierService::class);
        $lifecycle = app(MenuLifecycleService::class);

        $this->assertFalse($menu->isPublished());
        $this->assertTrue($lifecycle->publish($hotel, $outlet, $menu)->isPublished());

        $group = $groups->updateGroup($hotel, $outlet, $menu, $group, [
            'minimum_selections' => 1, 'status' => 'inactive',
        ]);
        $this->assertFalse($group->isActive());
        $this->assertSame(1, $group->minimum_selections);
        $this->assertTrue($groups->updateGroup($hotel, $outlet, $menu, $group, ['status' => 'active'])->isActive());

        $options = $this->optionService();
        $this->assertFalse($options->updateVariant($hotel, $outlet, $menu, $item, $variant, ['status' => 'inactive'])->isAvailable());
        $this->assertFalse($options->updateModifier($hotel, $outlet, $menu, $group, $modifier, ['status' => 'inactive'])->isAvailable());
        $options->archiveVariant($hotel, $outlet, $menu, $item, $variant);
        $options->archiveModifier($hotel, $outlet, $menu, $group, $modifier);
        $this->assertSoftDeleted($variant);
        $this->assertSoftDeleted($modifier);

        $lifecycle->unpublish($hotel, $outlet, $menu);
        app(MenuArchiveService::class)->archiveMenu($hotel, $outlet, $menu);
        $this->assertSoftDeleted($menu);
        $this->assertDatabaseHas('menu_items', ['id' => $item->id]);
    }

    public function test_price_changes_write_audit_records_and_roll_back_together(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        [$variant, $modifier] = $this->createOptions();
        $actor = User::findOrFail(1);
        $group = $modifier->group;
        $options = $this->optionService();
        $prices = app(MenuPriceChangeService::class);

        $changes = [
            'base' => [fn (string $amount) => $prices->change($hotel, $outlet, $menu, $item, $actor, $amount, 'Approved'), $item, 'price', '8000.00'],
            'variant' => [fn (string $amount) => $options->changeVariantPrice($hotel, $outlet, $menu, $item, $variant, $actor, $amount, 'Approved'), $variant, 'price', '9000.00'],
            'modifier' => [fn (string $amount) => $options->changeModifierPrice($hotel, $outlet, $menu, $group, $modifier, $actor, $amount, 'Approved'), $modifier, 'additional_price', '500.00'],
        ];

        foreach ($changes as $type => [$change, $record, $field, $original]) {
            $table = $type === 'base' ? 'menu_price_histories' : 'menu_option_price_histories';
            $history = $type === 'base' ? ['menu_item_id' => $item->id] : [
                'option_type' => $type, 'menu_id' => $menu->id, $type === 'variant' ? 'menu_item_variant_id' : 'menu_modifier_id' => $record->id,
            ];

            $this->assertSame('9500.25', $change('9500.25')->getAttribute($field));
            $this->assertDatabaseHas($table, $history + [
                'previous_price' => $original, 'new_price' => '9500.25', 'changed_by' => 1, 'currency' => 'RWF', 'reason' => 'Approved',
            ]);

            $change('9500.25');
            $this->assertSame(1, DB::table($table)->where($history)->count());

            DB::beginTransaction();
            try {
                $change('9700.00');
                $this->assertSame(2, DB::table($table)->where($history)->count());
            } finally {
                DB::rollBack();
            }
            $this->assertSame('9500.25', $record->refresh()->getAttribute($field));
            $this->assertSame(1, DB::table($table)->where($history)->count());
        }
    }

    public function test_image_storage_is_cleaned_when_model_creation_fails(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        $disk = Storage::fake('local');
        Event::listen('eloquent.creating: '.MenuItemImage::class, fn (): bool => false);

        try {
            app(MenuImageService::class)->upload($hotel, $outlet, $menu, $item, UploadedFile::fake()->image('image.png'));
            $this->fail('Expected image creation to fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Image creation was cancelled.', $exception->getMessage());
        }

        $this->assertDatabaseCount('menu_item_images', 0);
        $this->assertSame([], $disk->allFiles());
    }

    #[DataProvider('invalidUploads')]
    public function test_invalid_images_do_not_reach_storage(string $scenario): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        $disk = Storage::fake('local');
        $file = match ($scenario) {
            'size' => UploadedFile::fake()->image('image.png')->size(5121),
            'dimensions' => UploadedFile::fake()->image('image.png', 4097, 1),
            'svg' => UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            'invalid content' => UploadedFile::fake()->createWithContent('image.jpg', 'not an image'),
        };

        try {
            app(MenuImageService::class)->upload($hotel, $outlet, $menu, $item, $file);
            $this->fail('Expected the invalid image to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('image', $exception->errors());
        }

        $this->assertDatabaseCount('menu_item_images', 0);
        $this->assertSame([], $disk->allFiles());
    }

    public static function invalidUploads(): array
    {
        return [
            'over 5 MB' => ['size'],
            'over 4096 pixels' => ['dimensions'],
            'SVG' => ['svg'],
            'invalid raster' => ['invalid content'],
        ];
    }

    public function test_sixth_image_is_rejected_without_storage_side_effects(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        $disk = Storage::fake('local');
        $service = app(MenuImageService::class);
        $fixture = UploadedFile::fake()->image('photo.jpg');

        for ($index = 0; $index < 5; $index++) {
            $service->upload($hotel, $outlet, $menu, $item, $fixture);
        }

        try {
            $service->upload($hotel, $outlet, $menu, $item, $fixture);
            $this->fail('Expected sixth image to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('image', $exception->errors());
        }

        $this->assertCount(5, $disk->allFiles());
        $this->assertSame(1, $item->images()->where('is_primary', true)->count());
    }

    public function test_required_group_with_unavailable_modifier_blocks_ordering(): void
    {
        [, $modifier] = $this->createOptions();
        $group = $modifier->group;
        $group->forceFill(['minimum_selections' => 1])->save();
        $rules = app(MenuModifierRules::class);
        $this->assertTrue($rules->hasAvailableChoices($group));

        $modifier->forceFill(['is_available' => false])->save();
        $this->assertFalse($rules->hasAvailableChoices($group->refresh()));
        $group->forceFill(['minimum_selections' => 0])->save();
        $this->assertTrue($rules->hasAvailableChoices($group));
    }

    public function test_item_reassignment_accepts_local_records_and_rejects_cross_menu_category(): void
    {
        [$hotel, $outlet, $menu, $item] = $this->catalog();
        $category = $menu->categories()->forceCreate(['code' => 'SIDES', 'name' => 'Sides']);
        $stationPublicId = (string) Str::ulid();
        DB::table('outlet_preparation_stations')->insert([
            'id' => 2, 'hotel_id' => 1, 'outlet_id' => 1, 'public_id' => $stationPublicId,
        ]);

        $service = app(MenuItemLifecycleService::class);
        $item = $service->update($hotel, $outlet, $menu, $item, [
            'category_public_id' => $category->public_id,
            'station_public_id' => $stationPublicId,
        ]);
        $this->assertSame($category->id, $item->category->id);
        $this->assertSame(2, $item->preparationStation->id);

        $otherCategory = Menu::findOrFail(2)->categories()->firstOrFail();
        $this->expectException(ModelNotFoundException::class);
        $service->update($hotel, $outlet, $menu, $item, ['category_public_id' => $otherCategory->public_id]);
    }

    public function test_publication_and_archive_audit_include_actor_after_commit(): void
    {
        [$hotel, $outlet, $menu] = $this->catalog();
        $actor = User::findOrFail(1);
        Log::spy();
        $lifecycle = app(MenuLifecycleService::class);

        DB::transaction(function () use ($lifecycle, $hotel, $outlet, $menu, $actor): void {
            $lifecycle->publish($hotel, $outlet, $menu, $actor);
            Log::shouldNotHaveReceived('notice');
        });

        $lifecycle->unpublish($hotel, $outlet, $menu, $actor);
        app(MenuArchiveService::class)->archiveMenu($hotel, $outlet, $menu, $actor);
        foreach (['published', 'unpublished', 'archived'] as $event) {
            Log::shouldHaveReceived('notice')
                ->withArgs(fn (string $message, array $context): bool => $message === 'menus.'.$event
                    && $context['actor_id'] === $actor->id
                    && $context['record_public_id'] === $menu->public_id)
                ->once();
        }
    }

    private function createOptions(): array
    {
        $variant = new MenuItemVariant;
        $variant->forceFill([
            'menu_item_id' => 1, 'code' => 'LARGE', 'name' => 'Large', 'price' => '9000.00',
        ])->save();
        $modifier = new MenuModifier;
        $modifier->forceFill([
            'menu_modifier_group_id' => 1, 'code' => 'CHEESE', 'name' => 'Cheese', 'additional_price' => '500.00',
        ])->save();

        return [$variant->refresh(), $modifier->refresh()];
    }

    private function catalog(): array
    {
        // The hotel module is absent in this checkout. This model serves only the isolated hotel fixture.
        if (! class_exists(Hotel::class)) {
            class_alias(MenuHotelFixture::class, Hotel::class);
        }

        return [Hotel::findOrFail(1), Outlet::findOrFail(1), Menu::findOrFail(1), MenuItem::findOrFail(1)];
    }

    private function optionService(): MenuOptionUpdateService
    {
        $settings = $this->createMock(HotelSettingsService::class);
        $settings->method('get')->with($this->isInstanceOf(Hotel::class), 'general.currency')->willReturn('RWF');
        $this->app->instance(HotelSettingsService::class, $settings);

        return app(MenuOptionUpdateService::class);
    }
}

class MenuHotelFixture extends Model
{
    protected $table = 'hotels';
}
