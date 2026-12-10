<?php

namespace Tests\Feature\Menu;

use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\MenuModifier;
use App\Modules\Menu\Policies\MenuScopeAuthorization;
use App\Modules\Menu\Services\MenuArchiveService;
use App\Modules\Menu\Services\MenuItemLifecycleService;
use App\Modules\Menu\Services\MenuOptionUpdateService;
use App\Modules\Menu\Services\MenuPriceService;
use App\Modules\Menu\Services\MenuService;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuManagementTest extends TestCase
{
    private function options(): MenuOptionUpdateService
    {
        return new MenuOptionUpdateService(
            app(MenuService::class),
            app(MenuItemLifecycleService::class),
            app(MenuPriceService::class),
            $this->createMock(HotelSettingsService::class)
        );
    }

    public function test_option_name_can_be_updated(): void
    {
        $data = $this->options()->validateInformation([
            'name' => 'Large Portion',
        ]);

        $this->assertSame('Large Portion', $data['name']);
    }

    public function test_option_status_can_be_updated(): void
    {
        $data = $this->options()->validateInformation([
            'status' => 'inactive',
        ]);

        $this->assertSame('inactive', $data['status']);
    }

    public function test_option_availability_can_be_updated(): void
    {
        $data = $this->options()->validateInformation([
            'is_available' => false,
        ]);

        $this->assertFalse($data['is_available']);
    }

    public function test_option_update_cannot_change_price(): void
    {
        $this->expectException(ValidationException::class);

        $this->options()->validateInformation([
            'price' => '10000.00',
        ]);
    }

    public function test_option_update_cannot_change_additional_price(): void
    {
        $this->expectException(ValidationException::class);

        $this->options()->validateInformation([
            'additional_price' => '1500.00',
        ]);
    }

    public function test_option_update_ignores_ownership_fields(): void
    {
        $data = $this->options()->validateInformation([
            'name' => 'Large',
            'menu_item_id' => 999,
            'menu_modifier_group_id' => 999,
            'hotel_id' => 999,
        ]);

        $this->assertSame([
            'name' => 'Large',
        ], $data);
    }

    public function test_invalid_option_status_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->options()->validateInformation([
            'status' => 'unknown',
        ]);
    }

    public function test_menu_uses_soft_deletes(): void
    {
        $this->assertContains(
            SoftDeletes::class,
            class_uses_recursive(Menu::class)
        );
    }

    public function test_category_uses_soft_deletes(): void
    {
        $this->assertContains(
            SoftDeletes::class,
            class_uses_recursive(MenuCategory::class)
        );
    }

    public function test_product_uses_soft_deletes(): void
    {
        $this->assertContains(
            SoftDeletes::class,
            class_uses_recursive(MenuItem::class)
        );
    }

    public function test_inactive_variant_cannot_be_ordered(): void
    {
        $variant = new MenuItemVariant;

        $variant->forceFill([
            'status' => 'inactive',
            'is_available' => true,
        ]);

        $this->assertFalse($variant->isAvailable());
    }

    public function test_inactive_modifier_cannot_be_ordered(): void
    {
        $modifier = new MenuModifier;

        $modifier->forceFill([
            'status' => 'inactive',
            'is_available' => true,
        ]);

        $this->assertFalse($modifier->isAvailable());
    }

    public function test_archive_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            MenuArchiveService::class,
            app(MenuArchiveService::class)
        );
    }

    public function test_scope_authorization_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            MenuScopeAuthorization::class,
            app(MenuScopeAuthorization::class)
        );
    }
}
