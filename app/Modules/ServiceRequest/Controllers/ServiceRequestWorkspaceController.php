<?php

namespace App\Modules\ServiceRequest\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\ServiceRequest\Policies\ServiceRequestAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceRequestWorkspaceController extends Controller
{
    public function __construct(
        private ServiceRequestAuthorization $authorization,
        private OutletAccess $outletAccess
    ) {}

    public function outlets(Request $request, Hotel $hotel)
    {
        Gate::forUser($request->user())->authorize(
            'service-requests.view',
            $hotel
        );

        return $this->outletAccess
            ->visible(
                Outlet::query(),
                $request->user(),
                $hotel
            )
            ->orderBy('name')
            ->paginate(20)
            ->through(fn (Outlet $outlet) => [
                'public_id' => $outlet->public_id,
                'name' => $outlet->name,
                'code' => $outlet->code,
                'type' => $outlet->type,
                'status' => $outlet->status,
                'operational_status' => $outlet->operational_status,
            ]);
    }

    public function options(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $user = $request->user();

        $this->authorization->authorize(
            $user,
            $hotel,
            $outlet,
            'service-requests.view'
        );

        $permissions = [];

        foreach (
            array_keys(config('service_request_permissions', [])) as $permission
        ) {
            $permissions[$permission] = Gate::forUser($user)
                ->allows($permission, [$hotel, $outlet]);
        }

        return response()->json([
            'data' => [
                'outlet' => [
                    'public_id' => $outlet->public_id,
                    'name' => $outlet->name,
                    'status' => $outlet->status,
                    'operational_status' => $outlet->operational_status,
                ],

                'permissions' => $permissions,

                'types' => config('service_requests.types'),

                'statuses' => config('service_requests.statuses'),

                'priorities' => config('service_requests.priorities'),

                'transitions' => config('service_requests.transitions'),

                'active_statuses' => config(
                    'service_requests.active_statuses'
                ),

                'terminal_statuses' => config(
                    'service_requests.terminal_statuses'
                ),

                'default_response_seconds' => config(
                    'service_requests.default_response_seconds'
                ),

                'default_escalation_seconds' => config(
                    'service_requests.default_escalation_seconds'
                ),

                'maximum_note_length' => config(
                    'service_requests.maximum_note_length'
                ),

                'schedule_enabled' => config(
                    'service_requests.schedule_enabled'
                ),
            ],
        ]);
    }

    public function statistics(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $query = $this->authorization->visibleQuery(
            $request->user(),
            $hotel,
            $outlet
        );

        $statuses = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $priorities = (clone $query)
            ->selectRaw('priority, COUNT(*) as total')
            ->groupBy('priority')
            ->pluck('total', 'priority');

        $active = (clone $query)->active();

        $byStatus = [];

        foreach (config('service_requests.statuses', []) as $status) {
            $byStatus[$status] = (int) ($statuses[$status] ?? 0);
        }

        $byPriority = [];

        foreach (config('service_requests.priorities', []) as $priority) {
            $byPriority[$priority] = (int) ($priorities[$priority] ?? 0);
        }

        return response()->json([
            'data' => [
                'total' => array_sum($byStatus),

                'active' => (clone $active)->count(),

                'by_status' => $byStatus,

                'by_priority' => $byPriority,

                'overdue' => (clone $query)
                    ->where('status', 'pending')
                    ->whereNotNull('response_due_at')
                    ->where('response_due_at', '<=', now())
                    ->count(),

                'escalated' => (clone $active)
                    ->whereNotNull('escalated_at')
                    ->count(),

                'urgent' => (clone $active)
                    ->where('priority', 'urgent')
                    ->count(),

                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
