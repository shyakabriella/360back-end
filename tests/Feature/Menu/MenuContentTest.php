<?php

namespace Tests\Feature\Menu;

use App\Models\MenuItem;
use App\Models\MenuItemImage;
use App\Models\MenuModifier;
use App\Modules\Menu\Services\MenuImageService;
use App\Modules\Menu\Services\MenuTranslationService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuContentTest extends TestCase
{
    private function translations(): MenuTranslationService
    {
        return app(MenuTranslationService::class);
    }

    private function item(): MenuItem
    {
        $item = new MenuItem;

        $item->forceFill([
            'name' => 'Grilled Chicken',
            'description' => 'Fresh grilled chicken',
            'price' => '12000.00',
            'translations' => [
                'fr' => [
                    'name' => 'Poulet grille',
                ],
                'rw' => [
                    'name' => 'Inkoko yokeje',
                ],
            ],
        ]);

        return $item;
    }

    public function test_four_languages_are_supported(): void
    {
        $this->assertCount(
            4,
            config('menu_content.languages')
        );
    }

    public function test_french_translation_is_returned(): void
    {
        $this->assertSame(
            'Poulet grille',
            $this->translations()->localized(
                $this->item(), 'name', 'fr'
            )
        );
    }

    public function test_kinyarwanda_translation_is_returned(): void
    {
        $this->assertSame(
            'Inkoko yokeje',
            $this->translations()->localized(
                $this->item(), 'name', 'rw'
            )
        );
    }

    public function test_missing_translation_uses_original(): void
    {
        $this->assertSame(
            'Grilled Chicken',
            $this->translations()->localized(
                $this->item(), 'name', 'sw'
            )
        );
    }

    public function test_missing_description_uses_original(): void
    {
        $this->assertSame(
            'Fresh grilled chicken',
            $this->translations()->localized(
                $this->item(), 'description', 'fr'
            )
        );
    }

    public function test_unknown_language_uses_default(): void
    {
        $this->assertSame(
            'en',
            $this->translations()->language('unknown')
        );
    }

    public function test_translation_preserves_price(): void
    {
        $item = $this->item();

        $this->translations()->localized(
            $item, 'name', 'rw'
        );

        $this->assertSame('12000.00', $item->price);
    }

    public function test_translation_cannot_access_price_field(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        $this->translations()->localized(
            $this->item(), 'price', 'fr'
        );
    }

    public function test_valid_translation_is_accepted(): void
    {
        $data = $this->translations()->normalize([
            'language' => 'rw',
            'name' => 'Inkoko',
        ]);

        $this->assertSame('rw', $data['language']);
    }

    public function test_invalid_translation_language_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->translations()->normalize([
            'language' => 'unknown',
            'name' => 'Test',
        ]);
    }

    public function test_empty_translation_name_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->translations()->normalize([
            'language' => 'en',
            'name' => '',
        ]);
    }

    public function test_translation_description_can_be_restricted(): void
    {
        $this->expectException(ValidationException::class);

        $this->translations()->normalize([
            'language' => 'en',
            'name' => 'Extra Cheese',
            'description' => 'Description',
        ], false);
    }

    public function test_modifier_translation_is_supported(): void
    {
        $modifier = new MenuModifier;

        $modifier->forceFill([
            'name' => 'Extra Cheese',
            'translations' => [
                'fr' => ['name' => 'Fromage supplementaire'],
            ],
        ]);

        $this->assertSame(
            'Fromage supplementaire',
            $this->translations()->localized(
                $modifier, 'name', 'fr'
            )
        );
    }

    public function test_image_storage_path_is_hidden(): void
    {
        $image = new MenuItemImage;

        $image->storage_path = 'private/image.jpg';

        $this->assertArrayNotHasKey(
            'storage_path',
            $image->toArray()
        );
    }

    public function test_image_ownership_fields_are_guarded(): void
    {
        $image = new MenuItemImage;

        foreach ([
            'menu_item_id',
            'storage_path',
            'public_id',
        ] as $field) {
            $this->assertFalse(
                $image->isFillable($field)
            );
        }
    }

    public function test_image_route_uses_public_id(): void
    {
        $this->assertSame(
            'public_id',
            (new MenuItemImage)->getRouteKeyName()
        );
    }

    public function test_svg_upload_is_not_supported(): void
    {
        $this->assertNotContains(
            'image/svg+xml',
            config('menu_content.image_mime_types')
        );
    }

    public function test_image_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            MenuImageService::class,
            app(MenuImageService::class)
        );
    }
}
