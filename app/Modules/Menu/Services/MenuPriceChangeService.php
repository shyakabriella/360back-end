<?php

namespace App\Modules\Menu\Services;

use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuPriceHistory;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuPriceChangeService
{
    public function __construct(
        private MenuPriceService $prices,
        private MenuItemLifecycleService $items,
        private HotelSettingsService $settings
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        User $actor,
        string|int $price,
        string $reason
    ): MenuItem {
        $price = $this->prices->normalize($price);

        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A valid price change reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $menu, $item,
            $actor, $price, $reason
        ) {
            $item = $this->items->lockItem(
                $hotel, $outlet, $menu, $item
            );

            $previous = $item->price;

            if ($previous === $price) {
                return $item;
            }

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

            $history = new MenuPriceHistory;

            $history->forceFill([
                'menu_item_id' => $item->id,
                'changed_by' => $actor->id,
                'previous_price' => $previous,
                'new_price' => $price,
                'currency' => $currency,
                'reason' => $reason,
            ])->save();

            $item->forceFill([
                'price' => $price,
            ])->save();

            return $item->fresh();
        });
    }
}
