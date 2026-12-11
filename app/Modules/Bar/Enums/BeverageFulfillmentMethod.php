<?php

namespace App\Modules\Bar\Enums;

enum BeverageFulfillmentMethod: string
{
    case DirectStock = 'direct_stock';

    case FreshPreparation = 'fresh_preparation';

    case RecipeBased = 'recipe_based';

    public function requiresPreparation(): bool
    {
        return match ($this) {
            self::DirectStock => false,

            self::FreshPreparation,
            self::RecipeBased => true,
        };
    }

    public function usesRecipe(): bool
    {
        return $this === self::RecipeBased;
    }

    public function label(): string
    {
        return match ($this) {
            self::DirectStock => 'Direct stock',

            self::FreshPreparation => 'Fresh preparation',

            self::RecipeBased => 'Recipe based',
        };
    }
}
