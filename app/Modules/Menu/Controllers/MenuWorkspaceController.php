<?php

namespace App\Modules\Menu\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MenuWorkspaceController extends Controller
{
    public function outlets(
        Request $request,
        Hotel $hotel,
        OutletAccess $access
    ): JsonResponse {
        Gate::authorize('menus.view', $hotel);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = $access->visible(
            Outlet::query(),
            $request->user(),
            $hotel
        );

        if (! empty($data['search'])) {
            $search = $data['search'];

            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%');
            });
        }

        $outlets = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20, [
                'public_id',
                'name',
                'code',
                'type',
                'status',
                'operational_status',
                'qr_ordering_enabled',
            ]);

        return $this->response([
            'data' => $outlets->items(),
            'meta' => [
                'current_page' => $outlets->currentPage(),
                'last_page' => $outlets->lastPage(),
                'total' => $outlets->total(),
            ],
        ]);
    }

    public function options(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access,
        HotelSettingsService $settings
    ): JsonResponse {
        $access->authorize('menus.view', $hotel, $outlet);

        $permissions = [];

        foreach (
            array_keys(config('menu_permissions', [])) as $permission
        ) {
            $permissions[$permission] = Gate::forUser(
                $request->user()
            )->allows($permission, $hotel);
        }

        return $this->response([
            'data' => [
                'hotel' => [
                    'public_id' => $hotel->public_id,
                    'name' => $hotel->name,
                ],

                'outlet' => [
                    'public_id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'type' => $outlet->type,
                    'status' => $outlet->status,
                ],

                'currency' => $settings->get(
                    $hotel,
                    'general.currency'
                ),

                'permissions' => $permissions,

                'configuration' => config('digital_menu'),

                'content' => [
                    'languages' => config(
                        'menu_content.languages'
                    ),

                    'default_language' => config(
                        'menu_content.default_language'
                    ),

                    'image_maximum_kilobytes' => config(
                        'menu_content.image_maximum_kilobytes'
                    ),

                    'image_maximum_width' => config(
                        'menu_content.image_maximum_width'
                    ),

                    'image_maximum_height' => config(
                        'menu_content.image_maximum_height'
                    ),

                    'image_mime_types' => config(
                        'menu_content.image_mime_types'
                    ),
                ],
            ],
        ]);
    }

    public function statistics(
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize('menus.view', $hotel, $outlet);

        $menus = Menu::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id);

        $categories = MenuCategory::query()
            ->whereIn(
                'menu_id',
                (clone $menus)->select('id')
            );

        $items = MenuItem::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->whereIn(
                'menu_id',
                (clone $menus)->select('id')
            );

        return $this->response([
            'data' => [
                'total_menus' => (clone $menus)->count(),

                'published_menus' => (clone $menus)
                    ->where('status', 'published')
                    ->whereNotNull('published_at')
                    ->count(),

                'draft_menus' => (clone $menus)
                    ->where('status', 'draft')
                    ->count(),

                'inactive_menus' => (clone $menus)
                    ->where('status', 'inactive')
                    ->count(),

                'total_categories' => $categories->count(),

                'total_items' => (clone $items)->count(),

                'available_items' => (clone $items)
                    ->where('status', 'active')
                    ->where('availability_status', 'available')
                    ->count(),

                'sold_out_items' => (clone $items)
                    ->where('status', 'active')
                    ->where('availability_status', 'sold_out')
                    ->count(),

                'temporarily_unavailable_items' => (clone $items)
                    ->where('status', 'active')
                    ->where(
                        'availability_status',
                        'temporarily_unavailable'
                    )
                    ->count(),

                'inactive_items' => (clone $items)
                    ->where('status', 'inactive')
                    ->count(),
            ],
        ]);
    }

    public function stations(
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize('menus.view', $hotel, $outlet);

        $stations = OutletPreparationStation::query()
            ->where('outlet_id', $outlet->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(100, [
                'public_id',
                'name',
                'code',
                'type',
                'status',
            ]);

        return $this->response([
            'data' => $stations->items(),

            'meta' => [
                'current_page' => $stations->currentPage(),
                'last_page' => $stations->lastPage(),
                'total' => $stations->total(),
            ],
        ]);
    }

    private function response(array $data): JsonResponse
    {
        return response()->json($data)->withHeaders([
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
