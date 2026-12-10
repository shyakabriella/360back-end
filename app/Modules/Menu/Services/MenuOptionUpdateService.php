<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MenuOptionUpdateService
{
    public function __construct(
        private MenuService $menus,
        private MenuItemLifecycleService $items,
        private MenuPriceService $prices,
        private HotelSettingsService $settings
    ) {}

    public function validateInformation(array $data): array
    {
        $data = Validator::make($data, [
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
            ],
            'status' => [
                'sometimes', 'required', 'in:active,inactive',
            ],
            'is_available' => [
                'sometimes', 'boolean',
            ],
            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
            'price' => ['prohibited'],
            'additional_price' => ['prohibited'],
        ])->validate();

        unset($data['price'], $data['additional_price']);

        return $data;
    }

    public function updateVariant(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        array $data
    ): MenuItemVariant {
        $data = $this->validateInformation($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item, $variant, $data
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $variant = $item->variants()
                ->lockForUpdate()
                ->findOrFail($variant->id);

            $variant->forceFill($data)->save();

            return $variant->fresh();
        });
    }

    public function updateModifier(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        array $data
    ): MenuModifier {
        $data = $this->validateInformation($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $group, $modifier, $data
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $group = $menu->modifierGroups()
                ->lockForUpdate()
                ->findOrFail($group->id);

            $modifier = $group->modifiers()
                ->lockForUpdate()
                ->findOrFail($modifier->id);

            $modifier->forceFill($data)->save();

            return $modifier->fresh();
        });
    }

    public function archiveVariant(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        ?User $actor = null
    ): void {
        DB::transaction(function () use ($hotel, $outlet, $menu, $item, $variant, $actor) {
            $item = $this->items->lockItem($hotel, $outlet, $menu, $item);
            $variant = $item->variants()->lockForUpdate()->findOrFail($variant->id);
            if (! $variant->delete()) {
                throw new \RuntimeException('Catalog archive was cancelled.');
            }

            MenuLifecycleAudit::record('archived', $menu, $variant, $actor);
        });
    }

    public function archiveModifier(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        ?User $actor = null
    ): void {
        DB::transaction(function () use ($hotel, $outlet, $menu, $group, $modifier, $actor) {
            $menu = $this->menus->lockMenu($hotel, $outlet, $menu);
            $group = $menu->modifierGroups()->lockForUpdate()->findOrFail($group->id);
            $modifier = $group->modifiers()->lockForUpdate()->findOrFail($modifier->id);
            if (! $modifier->delete()) {
                throw new \RuntimeException('Catalog archive was cancelled.');
            }

            MenuLifecycleAudit::record('archived', $menu, $modifier, $actor);
        });
    }

    public function changeVariantPrice(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        User $actor,
        mixed $price,
        string $reason
    ): MenuItemVariant {
        $price = $this->prices->normalize($price);

        $this->prices->validateChange($actor, $reason);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item,
            $variant, $actor, $price, $reason
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $variant = $item->variants()
                ->lockForUpdate()
                ->findOrFail($variant->id);

            if ($variant->price === $price) {
                return $variant;
            }

            $this->recordHistory(
                $hotel,
                $menu,
                $actor,
                'variant',
                $variant->id,
                null,
                $variant->price,
                $price,
                $reason
            );

            if (! $variant->forceFill(['price' => $price])->save()) {
                throw new \RuntimeException('Price update was cancelled.');
            }

            return $variant->fresh();
        });
    }

    public function changeModifierPrice(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        User $actor,
        mixed $price,
        string $reason
    ): MenuModifier {
        $price = $this->prices->normalize($price, allowZero: true);

        $this->prices->validateChange($actor, $reason);

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $group,
            $modifier, $actor, $price, $reason
        ) {
            $menu = $this->menus->lockMenu(
                $hotel, $outlet, $menu
            );

            $group = $menu->modifierGroups()
                ->lockForUpdate()
                ->findOrFail($group->id);

            $modifier = $group->modifiers()
                ->lockForUpdate()
                ->findOrFail($modifier->id);

            if ($modifier->additional_price === $price) {
                return $modifier;
            }

            $this->recordHistory(
                $hotel,
                $menu,
                $actor,
                'modifier',
                null,
                $modifier->id,
                $modifier->additional_price,
                $price,
                $reason
            );

            if (! $modifier->forceFill(['additional_price' => $price])->save()) {
                throw new \RuntimeException('Price update was cancelled.');
            }

            return $modifier->fresh();
        });
    }

    private function recordHistory(
        Hotel $hotel,
        Menu $menu,
        User $actor,
        string $type,
        ?int $variantId,
        ?int $modifierId,
        string $previous,
        string $next,
        string $reason
    ): void {
        $currency = $this->settings->get(
            $hotel,
            'general.currency'
        );

        if (
            ! is_string($currency) ||
            ! preg_match('/\A[A-Z]{3}\z/', $currency)
        ) {
            throw ValidationException::withMessages([
                'currency' => 'Invalid hotel currency.',
            ]);
        }

        DB::table('menu_option_price_histories')->insert([
            'menu_id' => $menu->id,
            'menu_item_variant_id' => $variantId,
            'menu_modifier_id' => $modifierId,
            'changed_by' => $actor->id,
            'option_type' => $type,
            'previous_price' => $previous,
            'new_price' => $next,
            'currency' => $currency,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
