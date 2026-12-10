<?php

namespace App\Modules\Menu\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\MenuModifier;
use App\Models\MenuModifierGroup;
use App\Models\Outlet;
use App\Modules\Menu\Policies\MenuScopeAuthorization;
use App\Modules\Menu\Services\MenuModifierService;
use App\Modules\Menu\Services\MenuOptionUpdateService;
use App\Modules\Menu\Services\MenuVariantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuOptionController extends Controller
{
    public function __construct(
        private MenuScopeAuthorization $scope
    ) {}

    public function variants(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ) {
        $this->scope->authorize(
            'menus.variants.manage',
            $hotel, $outlet, $menu, $item
        );

        return $item->variants()
            ->orderBy('sort_order')
            ->get();
    }

    public function storeVariant(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuVariantService $service
    ) {
        $this->authorizeVariant(
            $hotel, $outlet, $menu, $item, true
        );

        return response()->json([
            'data' => $service->create(
                $hotel, $outlet, $menu,
                $item, $request->all()
            ),
        ], 201);
    }

    public function updateVariant(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeVariant(
            $hotel, $outlet, $menu, $item
        );

        return response()->json([
            'data' => $service->updateVariant(
                $hotel, $outlet, $menu,
                $item, $variant, $request->all()
            ),
        ]);
    }

    public function variantPrice(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeVariant(
            $hotel, $outlet, $menu, $item, true
        );

        $data = $this->priceData($request);

        return response()->json([
            'data' => $service->changeVariantPrice(
                $hotel, $outlet, $menu,
                $item, $variant, $request->user(),
                $data['price'], $data['reason']
            ),
        ]);
    }

    public function groups(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ) {
        $this->authorizeModifier($hotel, $outlet, $menu);

        return $menu->modifierGroups()
            ->with('modifiers')
            ->orderBy('sort_order')
            ->paginate(30);
    }

    public function storeGroup(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierService $service
    ) {
        $this->authorizeModifier($hotel, $outlet, $menu);

        return response()->json([
            'data' => $service->createGroup(
                $hotel, $outlet, $menu, $request->all()
            ),
        ], 201);
    }

    public function updateGroup(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifierService $service
    ) {
        $this->authorizeModifier($hotel, $outlet, $menu);

        return response()->json([
            'data' => $service->updateGroup($hotel, $outlet, $menu, $group, $request->all()),
        ]);
    }

    public function archiveVariant(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemVariant $variant,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeVariant($hotel, $outlet, $menu, $item);
        $service->archiveVariant($hotel, $outlet, $menu, $item, $variant, $request->user());

        return response()->noContent();
    }

    public function archiveModifier(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeModifier($hotel, $outlet, $menu);
        $service->archiveModifier($hotel, $outlet, $menu, $group, $modifier, $request->user());

        return response()->noContent();
    }

    public function storeModifier(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifierService $service
    ) {
        $this->authorizeModifier(
            $hotel, $outlet, $menu, true
        );

        return response()->json([
            'data' => $service->createModifier(
                $hotel, $outlet, $menu,
                $group, $request->all()
            ),
        ], 201);
    }

    public function updateModifier(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeModifier($hotel, $outlet, $menu);

        return response()->json([
            'data' => $service->updateModifier(
                $hotel, $outlet, $menu,
                $group, $modifier, $request->all()
            ),
        ]);
    }

    public function modifierPrice(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuModifierGroup $group,
        MenuModifier $modifier,
        MenuOptionUpdateService $service
    ) {
        $this->authorizeModifier(
            $hotel, $outlet, $menu, true
        );

        $data = $this->priceData($request);

        return response()->json([
            'data' => $service->changeModifierPrice(
                $hotel, $outlet, $menu,
                $group, $modifier, $request->user(),
                $data['price'], $data['reason']
            ),
        ]);
    }

    public function attachGroup(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuModifierGroup $group,
        MenuModifierService $service
    ) {
        $this->scope->authorize(
            'menus.modifiers.manage',
            $hotel, $outlet, $menu, $item
        );

        $service->attachGroup(
            $hotel, $outlet, $menu, $item, $group
        );

        return response()->noContent();
    }

    public function detachGroup(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuModifierGroup $group,
        MenuModifierService $service
    ) {
        $this->scope->authorize(
            'menus.modifiers.manage',
            $hotel, $outlet, $menu, $item
        );

        $service->detachGroup(
            $hotel, $outlet, $menu, $item, $group
        );

        return response()->noContent();
    }

    public function priceHistory(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ) {
        $this->scope->authorize(
            'menus.items.price.update',
            $hotel, $outlet, $menu
        );

        return DB::table('menu_option_price_histories')
            ->where('menu_id', $menu->id)
            ->latest('id')
            ->paginate(30);
    }

    private function authorizeVariant(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        bool $price = false
    ): void {
        $this->scope->authorize(
            'menus.variants.manage',
            $hotel, $outlet, $menu, $item
        );

        if ($price) {
            $this->scope->authorize(
                'menus.items.price.update',
                $hotel, $outlet, $menu, $item
            );
        }
    }

    private function authorizeModifier(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        bool $price = false
    ): void {
        $this->scope->authorize(
            'menus.modifiers.manage',
            $hotel, $outlet, $menu
        );

        if ($price) {
            $this->scope->authorize(
                'menus.items.price.update',
                $hotel, $outlet, $menu
            );
        }
    }

    private function priceData(Request $request): array
    {
        $data = $request->validate([
            'price' => ['required'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (! is_string($data['price']) && ! is_int($data['price'])) {
            throw ValidationException::withMessages([
                'price' => 'Use a decimal string or integer.',
            ]);
        }

        return $data;
    }
}
