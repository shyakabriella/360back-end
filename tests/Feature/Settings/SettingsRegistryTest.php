<?php

namespace Tests\Feature\Settings;

use App\Modules\Settings\Services\SettingsRegistry;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SettingsRegistryTest extends TestCase
{
    private function registry(): SettingsRegistry
    {
        return app(SettingsRegistry::class);
    }

    public function test_all_twelve_categories_exist(): void
    {
        $this->assertCount(
            12,
            $this->registry()->categories()
        );
    }

    public function test_default_currency(): void
    {
        $this->assertSame(
            'RWF',
            $this->registry()->get('general.currency')
        );
    }

    public function test_default_timezone(): void
    {
        $this->assertSame(
            'Africa/Kigali',
            $this->registry()->get('general.timezone')
        );
    }

    public function test_default_kitchen_preparation_time(): void
    {
        $this->assertSame(
            30,
            $this->registry()->get(
                'kitchen.default_preparation_minutes'
            )
        );
    }

    public function test_valid_override(): void
    {
        $settings = $this->registry()->resolve([
            'kitchen' => [
                'default_preparation_minutes' => 45,
            ],
        ]);

        $this->assertSame(
            45,
            $settings['kitchen']['default_preparation_minutes']
        );

        $this->assertTrue(
            $settings['kitchen']['acceptance_required']
        );
    }

    public function test_unknown_category_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->category('unknown');
    }

    public function test_unknown_setting_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('general', [
            'unknown_setting' => true,
        ]);
    }

    public function test_negative_preparation_time_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('kitchen', [
            'default_preparation_minutes' => -10,
        ]);
    }

    public function test_invalid_tax_percentage_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('billing', [
            'tax_percentage' => 150,
        ]);
    }

    public function test_invalid_voice_volume_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('notifications', [
            'voice_volume' => 101,
        ]);
    }

    public function test_invalid_timezone_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('general', [
            'timezone' => 'Invalid/Timezone',
        ]);
    }

    public function test_invalid_costing_method_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('inventory', [
            'costing_method' => 'unknown',
        ]);
    }

    public function test_password_policy_cannot_be_weakened(): void
    {
        $this->expectException(ValidationException::class);

        $this->registry()->validate('security', [
            'password_minimum_length' => 4,
        ]);
    }

    public function test_boolean_values_are_normalized(): void
    {
        $settings = $this->registry()->validate(
            'notifications',
            ['voice_alerts_enabled' => '0']
        );

        $this->assertFalse(
            $settings['voice_alerts_enabled']
        );
    }

    public function test_overrides_do_not_change_defaults(): void
    {
        $this->registry()->resolve([
            'general' => ['currency' => 'USD'],
        ]);

        $this->assertSame(
            'RWF',
            $this->registry()->get('general.currency')
        );
    }

    public function test_every_setting_has_a_validation_rule(): void
    {
        $defaults = Arr::dot(
            $this->registry()->defaults()
        );

        $rules = config('hotel_setting_rules');

        $this->assertEqualsCanonicalizing(
            array_keys($defaults),
            array_keys($rules)
        );
    }

    public function test_all_default_values_are_valid(): void
    {
        foreach ($this->registry()->defaults() as $category => $settings) {
            $validated = $this->registry()->validate(
                $category,
                $settings
            );

            $this->assertCount(
                count($settings),
                $validated
            );
        }
    }
}
