<?php

namespace App\Modules\Menu\Services;

use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class MenuModifierRules
{
    public function validLimits(
        string $type,
        int $minimum,
        int $maximum
    ): bool {
        if (! in_array($type, ['single', 'multiple'], true)) {
            return false;
        }

        if (
            $minimum < 0 ||
            $maximum < 1 ||
            $maximum > 30 ||
            $minimum > $maximum
        ) {
            return false;
        }

        return $type !== 'single' || $maximum === 1;
    }

    public function ensureLimits(
        string $type,
        int $minimum,
        int $maximum
    ): void {
        if (! $this->validLimits($type, $minimum, $maximum)) {
            throw ValidationException::withMessages([
                'maximum_selections' => 'Invalid modifier selection limits.',
            ]);
        }
    }

    public function validSelectionCount(
        MenuModifierGroup $group,
        int $count
    ): bool {
        return $group->isActive()
            && $this->validLimits(
                $group->selection_type,
                $group->minimum_selections,
                $group->maximum_selections
            )
            && $count >= $group->minimum_selections
            && $count <= $group->maximum_selections;
    }

    public function hasAvailableChoices(MenuModifierGroup $group): bool
    {
        return $group->isActive()
            && $this->validLimits($group->selection_type, $group->minimum_selections, $group->maximum_selections)
            && $group->modifiers->filter(fn (MenuModifier $modifier): bool => $modifier->isAvailable())->count()
                >= $group->minimum_selections;
    }

    public function validateSelections(
        MenuModifierGroup $group,
        Collection $modifiers
    ): void {
        $ids = $modifiers->map(
            fn ($modifier) => $modifier instanceof MenuModifier
                ? $modifier->id
                : null
        );

        if (
            ! $this->validSelectionCount(
                $group,
                $modifiers->count()
            ) ||
            $ids->contains(null) ||
            $ids->unique()->count() !== $ids->count()
        ) {
            throw ValidationException::withMessages([
                'modifiers' => 'Invalid modifier selection.',
            ]);
        }

        foreach ($modifiers as $modifier) {
            if (
                $group->id === null ||
                ! $modifier->isAvailable() ||
                (string) $modifier->menu_modifier_group_id
                    !== (string) $group->id
            ) {
                throw ValidationException::withMessages([
                    'modifiers' => 'Selected modifier is unavailable or invalid.',
                ]);
            }
        }
    }
}
