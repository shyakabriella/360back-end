<?php

namespace App\Modules\CustomerSession\Controllers;

use App\Domain\HotelManagement\TenantAccess;
use App\Http\Controllers\Controller;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\Outlet\Services\OutletAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SessionWorkspaceController extends Controller
{
    public function outlets(
        Request $request,
        Hotel $hotel,
        OutletAccess $access,
        TenantAccess $tenant
    ): JsonResponse {
        $tenant->hotel(
            $request->user(),
            $hotel,
            'customer-sessions.view'
        )->authorize();

        $data = $request->validate([
            'page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:1000000',
            ],
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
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
                'dine_in_enabled',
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
        OutletAccess $access
    ): JsonResponse {
        $access->authorize(
            'customer-sessions.view',
            $hotel,
            $outlet
        );

        $permissions = [];

        foreach (
            array_keys(
                config('customer_session_permissions', [])
            ) as $permission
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
                    'status' => $hotel->status,
                ],

                'outlet' => [
                    'public_id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'status' => $outlet->status,
                    'operational_status' => $outlet->operational_status,
                    'qr_ordering_enabled' => (bool) $outlet->qr_ordering_enabled,
                ],

                'permissions' => $permissions,

                'configuration' => [
                    'statuses' => config(
                        'customer_sessions.statuses'
                    ),

                    'live_statuses' => config(
                        'customer_sessions.live_statuses'
                    ),

                    'terminal_statuses' => config(
                        'customer_sessions.terminal_statuses'
                    ),

                    'transitions' => config(
                        'customer_sessions.transitions'
                    ),

                    'minimum_guest_count' => config(
                        'customer_sessions.minimum_guest_count'
                    ),

                    'maximum_guest_count' => config(
                        'customer_sessions.maximum_guest_count'
                    ),

                    'maximum_participants' => config(
                        'customer_sessions.maximum_participants'
                    ),

                    'request_timeout_minutes' => config(
                        'customer_sessions.request_timeout_minutes'
                    ),

                    'require_staff_approval' => config(
                        'customer_sessions.require_staff_approval'
                    ),

                    'allow_automatic_join' => config(
                        'customer_sessions.allow_automatic_join'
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
        $access->authorize(
            'customer-sessions.view',
            $hotel,
            $outlet
        );

        $query = CustomerSession::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id);

        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $statistics = [];

        foreach (
            config('customer_sessions.statuses', []) as $status
        ) {
            $statistics[$status] = (int) (
                $counts[$status] ?? 0
            );
        }

        $occupiedTables = (clone $query)
            ->whereIn('status', [
                'active',
                'payment_pending',
            ])
            ->distinct()
            ->count('outlet_table_id');

        return $this->response([
            'data' => [
                'total_sessions' => array_sum($statistics),

                'pending_sessions' => $statistics['pending'],

                'active_sessions' => $statistics['active'],

                'payment_pending_sessions' => $statistics['payment_pending'],

                'completed_sessions' => $statistics['completed'],

                'cancelled_sessions' => $statistics['cancelled'],

                'expired_sessions' => $statistics['expired'],

                'occupied_tables' => $occupiedTables,

                'by_status' => $statistics,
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
