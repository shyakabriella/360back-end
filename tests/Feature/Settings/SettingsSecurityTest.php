<?php

namespace Tests\Feature\Settings;

use App\Modules\Settings\Services\SettingsPermissionService;
use App\Modules\Settings\Services\SettingsRegistry;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingsSecurityTest extends TestCase
{
    public function test_all_twenty_five_permissions_exist(): void
    {
        $permissions = app(SettingsPermissionService::class);

        $this->assertCount(25, $permissions->all());
    }

    public function test_every_category_has_permissions(): void
    {
        $registry = app(SettingsRegistry::class);

        $permissions = app(SettingsPermissionService::class);

        foreach ($registry->categories() as $category) {
            $this->assertArrayHasKey(
                $permissions->permission($category, 'view'),
                $permissions->all()
            );

            $this->assertArrayHasKey(
                $permissions->permission($category, 'update'),
                $permissions->all()
            );
        }
    }

    public function test_invalid_category_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(SettingsPermissionService::class)
            ->permission('invalid', 'view');
    }

    public function test_invalid_permission_action_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(SettingsPermissionService::class)
            ->permission('billing', 'unauthorized');
    }

    public function test_decimal_tax_percentage_is_preserved(): void
    {
        $validated = app(SettingsRegistry::class)
            ->validate('billing', [
                'tax_percentage' => 17.5,
            ]);

        $this->assertSame(
            17.5,
            $validated['tax_percentage']
        );
    }

    public function test_decimal_service_charge_is_preserved(): void
    {
        $validated = app(SettingsRegistry::class)
            ->validate('billing', [
                'service_charge_percentage' => '5.5',
            ]);

        $this->assertSame(
            5.5,
            $validated['service_charge_percentage']
        );
    }

    public function test_integer_values_are_normalized(): void
    {
        $validated = app(SettingsRegistry::class)
            ->validate('kitchen', [
                'default_preparation_minutes' => '45',
            ]);

        $this->assertSame(
            45,
            $validated['default_preparation_minutes']
        );
    }

    public function test_login_activity_cannot_be_disabled(): void
    {
        $this->expectException(ValidationException::class);

        app(SettingsRegistry::class)->validate(
            'security',
            ['login_activity_enabled' => false]
        );
    }

    public function test_security_logging_remains_boolean(): void
    {
        $validated = app(SettingsRegistry::class)->validate(
            'security',
            ['login_activity_enabled' => '1']
        );

        $this->assertTrue(
            $validated['login_activity_enabled']
        );
    }

    public function test_invalid_session_duration_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(SettingsRegistry::class)->validate(
            'security',
            ['session_timeout_minutes' => 1440]
        );
    }

    public function test_invalid_branding_color_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(SettingsRegistry::class)->validate(
            'branding',
            ['primary_color' => 'invalid-color']
        );
    }

    public function test_settings_overrides_remain_isolated(): void
    {
        $registry = app(SettingsRegistry::class);

        $hotelA = $registry->resolve([
            'general' => ['currency' => 'USD'],
        ]);

        $hotelB = $registry->resolve([
            'general' => ['currency' => 'RWF'],
        ]);

        $this->assertSame('USD', $hotelA['general']['currency']);

        $this->assertSame('RWF', $hotelB['general']['currency']);
    }
}
