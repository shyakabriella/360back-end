<?php

namespace App\Modules\QrCode\Controllers;

use App\Domain\HotelManagement\TenantAccess;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;
use App\Modules\Outlet\Services\OutletAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class QrWorkspaceController extends Controller
{
    private const PERMISSIONS = [
        'qr-codes.view',
        'qr-codes.generate',
        'qr-codes.bulk-generate',
        'qr-codes.regenerate',
        'qr-codes.revoke',
        'qr-codes.download',
        'qr-codes.print',
        'qr-codes.history.view',
    ];

    public function outlets(
        Request $request,
        Hotel $hotel,
        OutletAccess $access,
        TenantAccess $tenant
    ): JsonResponse {
        $tenant->hotel(
            $request->user(),
            $hotel,
            'qr-codes.view'
        )->authorize();

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = $access->visible(
            Outlet::query(),
            $request->user(),
            $hotel
        )->where('hotel_id', $hotel->id);

        if (! empty($data['search'])) {
            $term = $data['search'];

            $query->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('code', 'like', "%{$term}%");
            });
        }

        $rows = $query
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
                'dine_in_enabled',
            ]);

        return $this->response([
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function options(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'qr-codes.view',
            $hotel,
            $outlet
        );

        $permissions = [];

        foreach (self::PERMISSIONS as $permission) {
            $permissions[$permission] = Gate::forUser(
                $request->user()
            )->allows($permission, $hotel);
        }

        return $this->response([
            'data' => [
                'hotel' => [
                    'public_id' => $hotel->public_id,
                    'name' => $hotel->name,
                    'status' => $hotel->status,
                ],
                'outlet' => [
                    'public_id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'code' => $outlet->code,
                    'status' => $outlet->status,
                    'operational_status' => $outlet->operational_status,
                    'qr_ordering_enabled' => (bool) $outlet->qr_ordering_enabled,
                    'dine_in_enabled' => (bool) $outlet->dine_in_enabled,
                ],
                'permissions' => $permissions,
                'maximum_bulk_generation' => config(
                    'table_qr.maximum_bulk_generation',
                    100
                ),
                'supported_download_format' => 'svg',
                'table_statuses' => config(
                    'outlet_tables.service_statuses',
                    []
                ),
            ],
        ]);
    }

    public function tables(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'qr-codes.view',
            $hotel,
            $outlet
        );

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes', 'integer', 'min:1', 'max:100',
            ],
        ]);

        $query = OutletTable::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->with('serviceArea:id,public_id,name,code');

        if (! empty($data['search'])) {
            $term = $data['search'];

            $query->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('code', 'like', "%{$term}%");
            });
        }

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $tables = $query
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate($data['per_page'] ?? 20);

        $codes = TableQrCode::query()
            ->where('hotel_id', $hotel->id)
            ->whereIn(
                'outlet_table_id',
                $tables->getCollection()->pluck('id')
            )
            ->get([
                'public_id',
                'outlet_table_id',
                'status',
                'version',
                'generated_at',
                'revoked_at',
            ])
            ->keyBy('outlet_table_id');

        $rows = $tables->getCollection()->map(
            function (OutletTable $table) use ($codes, $outlet) {
                $qr = $codes->get($table->id);

                return [
                    'public_id' => $table->public_id,
                    'name' => $table->name,
                    'code' => $table->code,
                    'capacity' => $table->capacity,
                    'shape' => $table->shape,
                    'status' => $table->status,
                    'service_status' => $table->service_status,
                    'qr_ordering_enabled' => (bool) $table->qr_ordering_enabled,

                    'generation_enabled' => $table->isActive()
                        && $outlet->isActive()
                        && $table->qr_ordering_enabled
                        && $outlet->qr_ordering_enabled
                        && $outlet->dine_in_enabled,

                    'service_area' => $table->serviceArea ? [
                        'public_id' => $table->serviceArea->public_id,
                        'name' => $table->serviceArea->name,
                        'code' => $table->serviceArea->code,
                    ] : null,

                    'qr_code' => $qr ? [
                        'public_id' => $qr->public_id,
                        'version' => $qr->version,
                        'status' => $qr->status,
                        'is_active' => $qr->isActive(),
                        'generated_at' => $qr->generated_at,
                        'revoked_at' => $qr->revoked_at,
                    ] : null,
                ];
            }
        );

        return $this->response([
            'data' => $rows->values(),
            'meta' => [
                'current_page' => $tables->currentPage(),
                'last_page' => $tables->lastPage(),
                'total' => $tables->total(),
            ],
        ]);
    }

    public function statistics(
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'qr-codes.view',
            $hotel,
            $outlet
        );

        $tables = OutletTable::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id);

        $codes = TableQrCode::query()
            ->where('hotel_id', $hotel->id)
            ->whereIn(
                'outlet_table_id',
                (clone $tables)->select('id')
            );

        $total = (clone $tables)->count();
        $generated = (clone $codes)->count();

        $eligible = $outlet->isActive()
            && $outlet->qr_ordering_enabled
            && $outlet->dine_in_enabled
            ? (clone $tables)
                ->where('status', 'active')
                ->where('qr_ordering_enabled', true)
                ->count()
            : 0;

        return $this->response([
            'data' => [
                'total_tables' => $total,
                'generated_qr_codes' => $generated,
                'active_qr_codes' => (clone $codes)
                    ->where('status', 'active')->count(),
                'revoked_qr_codes' => (clone $codes)
                    ->where('status', 'revoked')->count(),
                'without_qr_codes' => max(0, $total - $generated),
                'generation_enabled_tables' => $eligible,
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
