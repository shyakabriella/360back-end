<?php

namespace Tests\Feature\Menu;

use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\MenuPriceHistory;
use App\Modules\Menu\Services\MenuCategoryService;
use App\Modules\Menu\Services\MenuItemLifecycleService;
use App\Modules\Menu\Services\MenuLifecycleService;
use App\Modules\Menu\Services\MenuModifierRules;
use App\Modules\Menu\Services\MenuModifierService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuModifierRulesTest extends TestCase
{
    private function rules(): MenuModifierRules
    {
        return app(MenuModifierRules::class);
    }

    private function group(
        int $minimum = 0,
        int $maximum = 3
    ): MenuModifierGroup {
        $group = new MenuModifierGroup;

        $group->forceFill([
            'id' => 10,
            'menu_id' => 1,
            'status' => 'active',
            'selection_type' => 'multiple',
            'minimum_selections' => $minimum,
            'maximum_selections' => $maximum,
        ]);

        return $group;
    }

    private function modifier(
        int $id = 1,
        int $groupId = 10
    ): MenuModifier {
        $modifier = new MenuModifier;

        $modifier->forceFill([
            'id' => $id,
            'menu_modifier_group_id' => $groupId,
            'status' => 'active',
            'is_available' => true,
            'additional_price' => '1500.00',
        ]);

        return $modifier;
    }

    public function test_optional_group_limits_are_valid(): void
    {
        $this->assertTrue(
            $this->rules()->validLimits('multiple', 0, 3)
        );
    }

    public function test_required_single_choice_is_valid(): void
    {
        $this->assertTrue(
            $this->rules()->validLimits('single', 1, 1)
        );
    }

    public function test_single_choice_cannot_allow_two(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('single', 0, 2)
        );
    }

    public function test_minimum_cannot_exceed_maximum(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('multiple', 3, 2)
        );
    }

    public function test_negative_minimum_is_invalid(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('multiple', -1, 3)
        );
    }

    public function test_zero_maximum_is_invalid(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('multiple', 0, 0)
        );
    }

    public function test_unknown_selection_type_is_invalid(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('unknown', 0, 1)
        );
    }

    public function test_excessive_maximum_is_invalid(): void
    {
        $this->assertFalse(
            $this->rules()->validLimits('multiple', 0, 31)
        );
    }

    public function test_optional_group_allows_no_selection(): void
    {
        $this->assertTrue(
            $this->rules()->validSelectionCount(
                $this->group(), 0
            )
        );
    }

    public function test_required_group_rejects_no_selection(): void
    {
        $this->assertFalse(
            $this->rules()->validSelectionCount(
                $this->group(1, 3), 0
            )
        );
    }

    public function test_group_rejects_excessive_selections(): void
    {
        $this->assertFalse(
            $this->rules()->validSelectionCount(
                $this->group(0, 3), 4
            )
        );
    }

    public function test_inactive_group_rejects_selection(): void
    {
        $group = $this->group();

        $group->status = 'inactive';

        $this->assertFalse(
            $this->rules()->validSelectionCount($group, 1)
        );
    }

    public function test_valid_modifier_selections_are_accepted(): void
    {
        $this->rules()->validateSelections(
            $this->group(),
            collect([
                $this->modifier(1),
                $this->modifier(2),
            ])
        );

        $this->assertTrue(true);
    }

    public function test_duplicate_modifier_selection_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->validateSelections(
            $this->group(),
            collect([
                $this->modifier(1),
                $this->modifier(1),
            ])
        );
    }

    public function test_foreign_group_modifier_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->validateSelections(
            $this->group(),
            collect([$this->modifier(1, 999)])
        );
    }

    public function test_unavailable_modifier_is_rejected(): void
    {
        $modifier = $this->modifier();

        $modifier->is_available = false;

        $this->expectException(ValidationException::class);

        $this->rules()->validateSelections(
            $this->group(),
            collect([$modifier])
        );
    }

    public function test_inactive_modifier_is_unavailable(): void
    {
        $modifier = $this->modifier();

        $modifier->status = 'inactive';

        $this->assertFalse($modifier->isAvailable());
    }

    public function test_archived_modifier_is_unavailable(): void
    {
        $modifier = $this->modifier();

        $modifier->deleted_at = now();

        $this->assertFalse($modifier->isAvailable());
    }

    public function test_modifier_price_uses_decimal_cast(): void
    {
        $modifier = $this->modifier();

        $modifier->additional_price = '1500.5';

        $this->assertSame(
            '1500.50',
            $modifier->additional_price
        );
    }

    public function test_price_history_fields_are_guarded(): void
    {
        $history = new MenuPriceHistory;

        foreach ([
            'menu_item_id',
            'previous_price',
            'new_price',
            'changed_by',
        ] as $field) {
            $this->assertFalse(
                $history->isFillable($field)
            );
        }
    }

    public function test_additional_services_can_be_resolved(): void
    {
        foreach ([
            MenuLifecycleService::class,
            MenuCategoryService::class,
            MenuItemLifecycleService::class,
            MenuModifierService::class,
        ] as $service) {
            $this->assertInstanceOf(
                $service,
                app($service)
            );
        }
    }
}
