<?php

namespace App\Modules\WaiterAssignment\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\WaiterAssignmentHistory;
use App\Models\WaiterProfile;
use App\Modules\WaiterAssignment\Services\WaiterWorkloadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WaiterReportController extends Controller
{
    public function workload(
        Hotel $hotel,
        Outlet $outlet,
        WaiterWorkloadService $workload
    ) {
        $this->authorizeScope(
            'waiter-assignment.workload.view',
            $hotel,
            $outlet
        );

        return WaiterProfile::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->with('user')
            ->withCount([
                'tableAssignments' => fn ($query) => $query->active(),
                'sessionAssignments' => fn ($query) => $query->active(),
            ])
            ->orderBy('id')
            ->paginate(50)
            ->through(fn ($profile) => [
                'public_id' => $profile->public_id,
                'name' => $profile->user?->name,
                'status' => $profile->status,
                'availability_status' => $profile->availability_status,
                'maximum_tables' => $profile->maximum_tables,
                'assigned_tables' => $profile->table_assignments_count,
                'assigned_sessions' => $profile->session_assignments_count,
                'remaining_capacity' => $workload->remainingCapacity(
                    $profile,
                    $profile->table_assignments_count
                ),
                'workload_percentage' => $profile->maximum_tables > 0
                        ? round(
                            $profile->table_assignments_count
                            / $profile->maximum_tables * 100,
                            2
                        )
                        : null,
            ]);
    }

    public function history(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeScope(
            'waiter-assignment.history.view',
            $hotel,
            $outlet
        );

        $data = $request->validate([
            'event' => ['nullable', 'string', 'max:60'],
            'subject_public_id' => ['nullable', 'ulid'],
        ]);

        return WaiterAssignmentHistory::query()
            ->where('hotel_id', $hotel->id)
            ->where('outlet_id', $outlet->id)
            ->with('performedBy')
            ->when(
                $data['event'] ?? null,
                fn ($query, $event) => $query->where('event', $event)
            )
            ->when(
                $data['subject_public_id'] ?? null,
                fn ($query, $publicId) => $query->where(
                    'subject_public_id',
                    $publicId
                )
            )
            ->latest('id')
            ->paginate(50)
            ->through(fn ($history) => [
                'actor_type' => $history->actor_type,
                'performed_by' => $history->performedBy?->name,
                'event' => $history->event,
                'subject_type' => $history->subject_type,
                'subject_public_id' => $history->subject_public_id,
                'details' => $history->details,
                'reason' => $history->reason,
                'created_at' => $history->created_at,
            ]);
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet
    ): void {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        Gate::authorize(
            $permission,
            [$hotel, $outlet]
        );
    }
}
