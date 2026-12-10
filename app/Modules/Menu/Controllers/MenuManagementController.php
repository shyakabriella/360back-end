<?php

namespace App\Modules\Menu\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Modules\Menu\Policies\MenuScopeAuthorization;
use App\Modules\Menu\Services\MenuArchiveService;
use App\Modules\Menu\Services\MenuCategoryService;
use App\Modules\Menu\Services\MenuItemLifecycleService;
use App\Modules\Menu\Services\MenuItemService;
use App\Modules\Menu\Services\MenuLifecycleService;
use App\Modules\Menu\Services\MenuPriceChangeService;
use App\Modules\Menu\Services\MenuService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MenuManagementController extends Controller
{
    public function __construct(
        private MenuScopeAuthorization $scope
    ) {}

    public function index(Hotel $hotel, Outlet $outlet)
    {
        $this->scope->authorize('menus.view', $hotel, $outlet);

        return Menu::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->orderBy('sort_order')
            ->paginate(30);
    }

    public function store(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        MenuService $service
    ) {
        $this->scope->authorize('menus.create', $hotel, $outlet);

        return response()->json([
            'data' => $service->create(
                $hotel, $outlet, $request->all()
            ),
        ], 201);
    }

    public function show(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ) {
        $this->scope->authorize(
            'menus.view', $hotel, $outlet, $menu
        );

        return response()->json(['data' => $menu]);
    }

    public function update(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuLifecycleService $service
    ) {
        $this->scope->authorize(
            'menus.update', $hotel, $outlet, $menu
        );

        return response()->json([
            'data' => $service->update(
                $hotel, $outlet, $menu, $request->all()
            ),
        ]);
    }

    public function publish(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuLifecycleService $service
    ) {
        $this->scope->authorize(
            'menus.publish', $hotel, $outlet, $menu
        );

        return response()->json([
            'data' => $service->publish($hotel, $outlet, $menu, $request->user()),
        ]);
    }

    public function unpublish(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuLifecycleService $service
    ) {
        $this->scope->authorize(
            'menus.unpublish', $hotel, $outlet, $menu
        );

        return response()->json([
            'data' => $service->unpublish($hotel, $outlet, $menu, $request->user()),
        ]);
    }

    public function archive(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuArchiveService $service
    ) {
        $this->scope->authorize(
            'menus.archive', $hotel, $outlet, $menu
        );

        $service->archiveMenu($hotel, $outlet, $menu, $request->user());

        return response()->noContent();
    }

    public function categories(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ) {
        $this->scope->authorize(
            'menus.categories.view', $hotel, $outlet, $menu
        );

        return $menu->categories()
            ->orderBy('sort_order')
            ->paginate(50);
    }

    public function storeCategory(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuService $service
    ) {
        $this->scope->authorize(
            'menus.categories.create', $hotel, $outlet, $menu
        );

        return response()->json([
            'data' => $service->createCategory(
                $hotel, $outlet, $menu, $request->all()
            ),
        ], 201);
    }

    public function updateCategory(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        MenuCategoryService $service
    ) {
        $this->scope->authorize(
            'menus.categories.update',
            $hotel, $outlet, $menu, null, $category
        );

        return response()->json([
            'data' => $service->update(
                $hotel, $outlet, $menu,
                $category, $request->all()
            ),
        ]);
    }

    public function archiveCategory(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuCategory $category,
        MenuArchiveService $service
    ) {
        $this->scope->authorize(
            'menus.categories.archive',
            $hotel, $outlet, $menu, null, $category
        );

        $service->archiveCategory(
            $hotel, $outlet, $menu, $category, $request->user());

        return response()->noContent();
    }

    public function items(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu
    ) {
        $this->scope->authorize(
            'menus.items.view', $hotel, $outlet, $menu
        );

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return $menu->items()
            ->with(['category', 'preparationStation'])
            ->when(
                $data['search'] ?? null,
                fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%')
            )
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->orderBy('sort_order')
            ->paginate(30);
    }

    public function storeItem(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItemService $service
    ) {
        $this->scope->authorize(
            'menus.items.create', $hotel, $outlet, $menu
        );

        $this->scope->authorize(
            'menus.items.price.update', $hotel, $outlet, $menu
        );

        return response()->json([
            'data' => $service->create(
                $hotel, $outlet, $menu, $request->all()
            ),
        ], 201);
    }

    public function showItem(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ) {
        $this->scope->authorize(
            'menus.items.view', $hotel, $outlet, $menu, $item
        );

        return response()->json([
            'data' => $item->load([
                'category',
                'preparationStation',
                'variants',
                'images',
                'modifierGroups.modifiers',
            ]),
        ]);
    }

    public function updateItem(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemLifecycleService $service
    ) {
        $this->scope->authorize(
            'menus.items.update', $hotel, $outlet, $menu, $item
        );

        return response()->json([
            'data' => $service->update(
                $hotel, $outlet, $menu,
                $item, $request->all()
            ),
        ]);
    }

    public function availability(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuItemLifecycleService $service
    ) {
        $this->scope->authorize(
            'menus.items.availability.update',
            $hotel, $outlet, $menu, $item
        );

        $data = $request->validate([
            'availability_status' => [
                'required',
                'in:available,sold_out,temporarily_unavailable',
            ],
        ]);

        return response()->json([
            'data' => $service->changeAvailability(
                $hotel, $outlet, $menu,
                $item, $data['availability_status']
            ),
        ]);
    }

    public function price(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuPriceChangeService $service
    ) {
        $this->scope->authorize(
            'menus.items.price.update',
            $hotel, $outlet, $menu, $item
        );

        $data = $request->validate([
            'price' => ['required'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (! is_string($data['price']) && ! is_int($data['price'])) {
            throw ValidationException::withMessages([
                'price' => 'Use a decimal string or integer.',
            ]);
        }

        return response()->json([
            'data' => $service->change(
                $hotel, $outlet, $menu, $item,
                $request->user(),
                $data['price'],
                $data['reason']
            ),
        ]);
    }

    public function priceHistory(
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item
    ) {
        $this->scope->authorize(
            'menus.items.price.update',
            $hotel, $outlet, $menu, $item
        );

        return $item->priceHistories()
            ->latest('id')
            ->paginate(30);
    }

    public function archiveItem(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        Menu $menu,
        MenuItem $item,
        MenuArchiveService $service
    ) {
        $this->scope->authorize(
            'menus.items.archive',
            $hotel, $outlet, $menu, $item
        );

        $service->archiveItem(
            $hotel, $outlet, $menu, $item, $request->user());

        return response()->noContent();
    }
}
