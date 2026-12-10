<?php

namespace App\Modules\Menu\Services;

use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Models\Menu;
use App\Modules\CustomerSession\Services\ParticipantAccessRules;
use App\Modules\Outlet\Services\OutletScheduleService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Carbon\CarbonImmutable;

class CustomerMenuService
{
    public function __construct(
        private MenuAvailabilityRules $availability,
        private MenuTranslationService $translations,
        private ParticipantAccessRules $participants,
        private HotelSettingsService $settings,
        private OutletScheduleService $schedule,
        private HotelQrAccessVerifier $hotels,
        private MenuModifierRules $modifierRules
    ) {}

    public function authorizeBrowsing(
        CustomerSession $session,
        CustomerSessionParticipant $participant
    ): void {
        abort_unless(
            $this->participants->canAccess(
                $participant, $session
            ),
            403
        );

        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        abort_unless(
            $hotel &&
            $outlet &&
            $table &&
            $this->hotels->allowsQrAccess($hotel) &&
            $outlet->isActive() &&
            (int) $outlet->hotel_id === (int) $hotel->id &&
            (int) $table->hotel_id === (int) $hotel->id &&
            (int) $table->outlet_id === (int) $outlet->id,
            403
        );

    }

    public function get(
        CustomerSession $session,
        CustomerSessionParticipant $participant,
        string $language = 'en'
    ): array {
        $this->authorizeBrowsing($session, $participant);

        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        $language = $this->translations->language($language);

        $timezone = $this->settings->get(
            $hotel,
            'general.timezone'
        );

        $operational = $this->schedule->isOperational(
            $outlet,
            CarbonImmutable::now($timezone)
        );

        $orderingAllowed =
            $operational &&
            $outlet->qr_ordering_enabled &&
            $outlet->dine_in_enabled &&
            $table->isActive() &&
            $table->qr_ordering_enabled &&
            $table->service_status === 'occupied' &&
            (
                ! $table->service_area_id ||
                (
                    $table->serviceArea &&
                    $table->serviceArea->status === 'active' &&
                    (int) $table->serviceArea->outlet_id === (int) $outlet->id
                )
            ) &&
            $this->settings->get(
                $hotel,
                'restaurant.qr_ordering_enabled'
            ) &&
            $this->participants->canPlaceOrder(
                $participant, $session
            );

        $menus = Menu::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->published()
            ->whereNotNull('published_at')
            ->with([
                'categories' => fn ($query) => $query->where('status', 'active')
                    ->orderBy('sort_order'),

                'categories.items' => fn ($query) => $query->where('status', 'active')
                    ->orderBy('sort_order'),

                'categories.items.preparationStation.department',

                'categories.items.images' => fn ($query) => $query->orderByDesc('is_primary')
                    ->orderBy('sort_order'),

                'categories.items.variants' => fn ($query) => $query->where('status', 'active')
                    ->orderBy('sort_order'),

                'categories.items.modifierGroups' => fn ($query) => $query->where('menu_modifier_groups.status', 'active')
                    ->orderBy('menu_modifier_groups.sort_order'),

                'categories.items.modifierGroups.modifiers' => fn ($query) => $query->where('status', 'active')
                    ->orderBy('sort_order'),
            ])
            ->orderBy('sort_order')
            ->get();

        return [
            'hotel_name' => $hotel->name,
            'outlet_name' => $outlet->name,
            'language' => $language,

            'currency' => $this->settings->get(
                $hotel,
                'general.currency'
            ),

            'ordering_allowed' => (bool) $orderingAllowed,

            'menus' => $menus->map(function ($menu) use (
                $outlet, $language, $orderingAllowed
            ) {
                return [
                    'public_id' => $menu->public_id,
                    'name' => $this->translations->localized(
                        $menu, 'name', $language
                    ),
                    'description' => $this->translations->localized(
                        $menu, 'description', $language
                    ),
                    'type' => $menu->type,

                    'categories' => $menu->categories->map(
                        function ($category) use (
                            $menu, $outlet,
                            $language, $orderingAllowed
                        ) {
                            $items = $category->items->filter(
                                fn ($item) => $this->availability->isVisible(
                                    $outlet,
                                    $menu,
                                    $category,
                                    $item
                                )
                            );

                            return [
                                'public_id' => $category->public_id,
                                'name' => $this->translations->localized(
                                    $category, 'name', $language
                                ),

                                'items' => $items->map(
                                    function ($item) use (
                                        $menu, $category,
                                        $outlet, $language,
                                        $orderingAllowed
                                    ) {
                                        $station = $item->preparationStation;

                                        $canOrder = $orderingAllowed &&
                                            $station &&
                                            $this->availability->canOrder(
                                                $outlet,
                                                $menu,
                                                $category,
                                                $item,
                                                $station
                                            ) &&
                                            (
                                                ! $station->department_id ||
                                                $station->department?->status === 'active'
                                            );

                                        $groups = $item->modifierGroups
                                            ->filter(fn ($group) => (int) $group->menu_id === (int) $menu->id
                                            );

                                        $canOrder = $canOrder && $groups->every(
                                            fn ($group) => $this->modifierRules->hasAvailableChoices($group)
                                        );

                                        return [
                                            'public_id' => $item->public_id,

                                            'name' => $this->translations->localized(
                                                $item, 'name', $language
                                            ),

                                            'description' => $this->translations->localized(
                                                $item, 'description', $language
                                            ),

                                            'price' => $item->price,

                                            'availability_status' => $item->availability_status,

                                            'can_order' => (bool) $canOrder,

                                            'is_vegetarian' => $item->is_vegetarian,

                                            'is_vegan' => $item->is_vegan,

                                            'contains_alcohol' => $item->contains_alcohol,

                                            'allergens' => $item->allergens,

                                            'images' => $item->images->map(
                                                fn ($image) => [
                                                    'public_id' => $image->public_id,
                                                    'alt_text' => $image->alt_text,
                                                    'is_primary' => $image->is_primary,
                                                    'path' => '/api/v1/customer/menu/images/'
                                                        .$image->public_id,
                                                ]
                                            )->values(),

                                            'variants' => $item->variants->map(
                                                fn ($variant) => [
                                                    'public_id' => $variant->public_id,

                                                    'name' => $this->translations->localized(
                                                        $variant, 'name', $language
                                                    ),

                                                    'price' => $variant->price,

                                                    'is_available' => $variant->isAvailable(),
                                                ]
                                            )->values(),

                                            'modifier_groups' => $groups->map(
                                                fn ($group) => [
                                                    'public_id' => $group->public_id,

                                                    'name' => $this->translations->localized(
                                                        $group, 'name', $language
                                                    ),

                                                    'selection_type' => $group->selection_type,

                                                    'minimum_selections' => $group->minimum_selections,

                                                    'maximum_selections' => $group->maximum_selections,

                                                    'modifiers' => $group->modifiers->map(
                                                        fn ($modifier) => [
                                                            'public_id' => $modifier->public_id,

                                                            'name' => $this->translations->localized(
                                                                $modifier, 'name', $language
                                                            ),

                                                            'additional_price' => $modifier->additional_price,

                                                            'is_available' => $modifier->isAvailable(),
                                                        ]
                                                    )->values(),
                                                ]
                                            )->values(),
                                        ];
                                    }
                                )->values(),
                            ];
                        }
                    )->values(),
                ];
            })->values(),
        ];
    }
}
