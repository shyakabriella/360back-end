<?php

namespace App\Modules\Table\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Modules\Outlet\Services\OutletAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TableWorkspaceController extends Controller
{
    public function outlets(
        Request $request,
        Hotel $hotel,
        OutletAccess $access
    ): JsonResponse {
        Gate::authorize('tables.view', $hotel);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);

        $query = $access->visible(
            Outlet::query(),
            $request->user(),
            $hotel
        );

        if (! empty($filters['search'])) {
            $search = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $filters['search']
            );

            $query->where(function ($query) use ($search): void {
                $query->whereRaw(
                    "name LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                )->orWhereRaw(
                    "code LIKE ? ESCAPE '!'",
                    ["%{$search}%"]
                );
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
            ]);

        return response()->json([
            'data' => $outlets->items(),
            'meta' => [
                'current_page' => $outlets->currentPage(),
                'last_page' => $outlets->lastPage(),
                'total' => $outlets->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function options(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'tables.view',
            $hotel,
            $outlet
        );

        $permissions = [];

        foreach (array_keys(config('table_permissions', [])) as $permission) {
            $permissions[$permission] = Gate::allows(
                $permission,
                $hotel
            );
        }

        $areas = $outlet->serviceAreas()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(
                100,
                ['public_id', 'name', 'code', 'type', 'status'],
                'area_page'
            );

        return response()->json([
            'data' => [
                'hotel' => [
                    'public_id' => $hotel->public_id,
                    'name' => $hotel->name,
                ],
                'outlet' => [
                    'public_id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'code' => $outlet->code,
                    'status' => $outlet->status,
                    'operational_status' => $outlet->operational_status,
                ],
                'permissions' => $permissions,
                'configuration' => config('outlet_tables', []),
                'areas' => [
                    'data' => $areas->items(),
                    'meta' => [
                        'current_page' => $areas->currentPage(),
                        'last_page' => $areas->lastPage(),
                        'total' => $areas->total(),
                    ],
                ],
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function statistics(
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'tables.view',
            $hotel,
            $outlet
        );

        $tables = OutletTable::query()
            ->where('outlet_id', $outlet->id);

        $statistics = [
            'total' => (clone $tables)->count(),
            'by_status' => (clone $tables)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'by_service_status' => (clone $tables)
                ->where('status', 'active')
                ->selectRaw('service_status, COUNT(*) as total')
                ->groupBy('service_status')
                ->pluck('total', 'service_status'),
        ];

        return response()->json([
            'data' => $statistics,
        ])->header('Cache-Control', 'private, no-store');
    }
}
