<?php

namespace Tests\Feature\Menu;

use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Modules\Menu\Services\MenuAvailabilityRules;
use App\Modules\Menu\Services\MenuItemService;
use App\Modules\Menu\Services\MenuPriceService;
use App\Modules\Menu\Services\MenuService;
use App\Modules\Menu\Services\MenuVariantService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuRulesTest extends TestCase
{
    private function prices(): MenuPriceService
    {
        return app(MenuPriceService::class);
    }

    private function fixtures(): array
    {
        $outlet = new Outlet;

        $outlet->forceFill([
            'id' => 10,
            'hotel_id' => 1,
            'status' => 'active',
        ]);

        $menu = new Menu;

        $menu->forceFill([
            'id' => 20,
            'hotel_id' => 1,
            'outlet_id' => 10,
            'status' => 'published',
            'published_at' => now(),
        ]);

        $category = new MenuCategory;

        $category->forceFill([
            'id' => 30,
            'menu_id' => 20,
            'status' => 'active',
        ]);

        $item = new MenuItem;

        $item->forceFill([
            'id' => 40,
            'hotel_id' => 1,
            'outlet_id' => 10,
            'menu_id' => 20,
            'menu_category_id' => 30,
            'preparation_station_id' => 50,
            'status' => 'active',
            'availability_status' => 'available',
            'price' => '12000.00',
        ]);

        $station = new OutletPreparationStation;

        $station->forceFill([
            'id' => 50,
            'hotel_id' => 1,
            'outlet_id' => 10,
            'status' => 'active',
        ]);

        return [
            $outlet,
            $menu,
            $category,
            $item,
            $station,
        ];
    }

    private function available(array $fixtures): bool
    {
        return app(MenuAvailabilityRules::class)
            ->canOrder(...$fixtures);
    }

    public function test_eight_menu_types_exist(): void
    {
        $this->assertCount(
            8,
            config('digital_menu.menu_types')
        );
    }

    public function test_twenty_permissions_exist(): void
    {
        $this->assertCount(
            20,
            config('menu_permissions')
        );
    }

    public function test_whole_number_price(): void
    {
        $this->assertSame(
            '12000.00',
            $this->prices()->normalize(12000)
        );
    }

    public function test_decimal_price(): void
    {
        $this->assertSame(
            '2500.50',
            $this->prices()->normalize('2500.5')
        );
    }

    public function test_two_decimal_price(): void
    {
        $this->assertSame(
            '2500.75',
            $this->prices()->normalize('2500.75')
        );
    }

    public function test_zero_price_is_supported(): void
    {
        $this->assertSame(
            '0.00',
            $this->prices()->normalize('0')
        );
    }

    public function test_negative_price_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->prices()->normalize('-100');
    }

    public function test_three_decimal_places_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->prices()->normalize('2500.999');
    }

    public function test_scientific_notation_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->prices()->normalize('1e5');
    }

    public function test_excessive_price_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->prices()->normalize('1000000000');
    }

    public function test_maximum_price_fraction_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->prices()->normalize('999999999.01');
    }

    public function test_free_items_can_be_disabled(): void
    {
        config([
            'digital_menu.allow_free_items' => false,
        ]);

        $this->expectException(ValidationException::class);

        $this->prices()->normalize('0.00');
    }

    public function test_available_menu_item_can_be_ordered(): void
    {
        $this->assertTrue(
            $this->available($this->fixtures())
        );
    }

    public function test_draft_menu_cannot_be_ordered(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->status = 'draft';

        $this->assertFalse($this->available($fixtures));
    }

    public function test_unpublished_menu_cannot_be_ordered(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->published_at = null;

        $this->assertFalse($this->available($fixtures));
    }

    public function test_inactive_category_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[2]->status = 'inactive';

        $this->assertFalse($this->available($fixtures));
    }

    public function test_inactive_item_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[3]->status = 'inactive';

        $this->assertFalse($this->available($fixtures));
    }

    public function test_sold_out_item_cannot_be_ordered(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[3]->availability_status = 'sold_out';

        $this->assertFalse($this->available($fixtures));
    }

    public function test_sold_out_item_remains_visible(): void
    {
        [$outlet, $menu, $category, $item] =
            $this->fixtures();

        $item->availability_status = 'sold_out';

        $this->assertTrue(
            app(MenuAvailabilityRules::class)
                ->isVisible($outlet, $menu, $category, $item)
        );
    }

    public function test_inactive_station_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[4]->status = 'inactive';

        $this->assertFalse($this->available($fixtures));
    }

    public function test_cross_hotel_item_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[3]->hotel_id = 99;

        $this->assertFalse($this->available($fixtures));
    }

    public function test_cross_outlet_station_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[4]->outlet_id = 99;

        $this->assertFalse($this->available($fixtures));
    }

    public function test_cross_menu_category_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[2]->menu_id = 99;

        $this->assertFalse($this->available($fixtures));
    }

    public function test_archived_item_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[3]->deleted_at = now();

        $this->assertFalse($this->available($fixtures));
    }

    public function test_menu_item_fields_are_protected(): void
    {
        $item = new MenuItem;

        foreach ([
            'hotel_id',
            'outlet_id',
            'menu_id',
            'price',
            'status',
        ] as $field) {
            $this->assertFalse($item->isFillable($field));
        }
    }

    public function test_variant_can_be_ordered(): void
    {
        $item = $this->fixtures()[3];

        $variant = new MenuItemVariant;

        $variant->forceFill([
            'menu_item_id' => $item->id,
            'status' => 'active',
            'is_available' => true,
        ]);

        $this->assertTrue(
            app(MenuAvailabilityRules::class)
                ->canOrderVariant($item, $variant)
        );
    }

    public function test_foreign_variant_is_denied(): void
    {
        $item = $this->fixtures()[3];

        $variant = new MenuItemVariant;

        $variant->forceFill([
            'menu_item_id' => 99,
            'status' => 'active',
            'is_available' => true,
        ]);

        $this->assertFalse(
            app(MenuAvailabilityRules::class)
                ->canOrderVariant($item, $variant)
        );
    }

    public function test_unavailable_variant_is_denied(): void
    {
        $item = $this->fixtures()[3];

        $variant = new MenuItemVariant;

        $variant->forceFill([
            'menu_item_id' => $item->id,
            'status' => 'active',
            'is_available' => false,
        ]);

        $this->assertFalse(
            app(MenuAvailabilityRules::class)
                ->canOrderVariant($item, $variant)
        );
    }

    public function test_menu_services_can_be_resolved(): void
    {
        foreach ([
            MenuService::class,
            MenuItemService::class,
            MenuVariantService::class,
            MenuPriceService::class,
        ] as $service) {
            $this->assertInstanceOf(
                $service,
                app($service)
            );
        }
    }

    public function test_price_uses_decimal_cast(): void
    {
        $item = new MenuItem;

        $item->price = '12000.5';

        $this->assertSame('12000.50', $item->price);
    }
}
