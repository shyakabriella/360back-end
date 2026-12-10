<?php

namespace App\Modules\WaiterAssignment\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\WaiterProfile;
use App\Models\WaiterTableAssignment;
use App\Modules\WaiterAssignment\Services\AutomaticWaiterTableService;
use App\Modules\WaiterAssignment\Services\WaiterAssignmentReleaseService;
use App\Modules\WaiterAssignment\Services\WaiterRequestAssignmentService;
use App\Modules\WaiterAssignment\Services\WaiterSessionAssignmentService;
use App\Modules\WaiterAssignment\Services\WaiterSessionHandoverService;
use App\Modules\WaiterAssignment\Services\WaiterTableAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WaiterAllocationController extends Controller
{
    public function tables(
        Hotel $hotel,
        Outlet $outlet
    ) {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        Gate::authorize(
            'waiter-assignment.tables.view',
            [$hotel, $outlet]
        );

        return WaiterTableAssignment::query()
            ->where('outlet_id', $outlet->id)
            ->active()
            ->with([
                'outletTable',
                'waiterProfile.user',
            ])
            ->orderBy('id')
            ->paginate(50)
            ->through(fn ($assignment) => [
                'public_id' => $assignment->public_id,
                'table_public_id' => $assignment->outletTable?->public_id,
                'table_name' => $assignment->outletTable?->name,
                'waiter_public_id' => $assignment->waiterProfile?->public_id,
                'waiter_name' => $assignment->waiterProfile?->user?->name,
                'assignment_type' => $assignment->assignment_type,
                'assignment_source' => $assignment->assignment_source,
                'assigned_at' => $assignment->assigned_at,
            ]);
    }

    public function assignTable(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        WaiterTableAssignmentService $service
    ) {
        $data = $request->validate([
            'waiter_public_id' => ['required', 'ulid'],
            'assignment_type' => [
                'required',
                'in:primary,backup',
            ],
            'reason' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ]);

        Gate::authorize(
            'waiter-assignment.tables.assign',
            [$hotel, $outlet]
        );

        $profile = $this->findProfile(
            $hotel,
            $outlet,
            $data['waiter_public_id']
        );

        $assignment = $service->assign(
            $hotel,
            $outlet,
            $table,
            $profile,
            $request->user(),
            $data['assignment_type'],
            $data['reason'] ?? null
        );

        return $this->assignmentResponse($assignment);
    }

    public function autoAssign(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        AutomaticWaiterTableService $service
    ) {
        return $this->assignmentResponse(
            $service->allocate(
                $hotel,
                $outlet,
                $table,
                $request->user()
            )
        );
    }

    public function release(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        WaiterTableAssignment $assignment,
        WaiterAssignmentReleaseService $service
    ) {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ]);

        return $this->assignmentResponse(
            $service->release(
                $hotel,
                $outlet,
                $assignment,
                $request->user(),
                $data['reason']
            )
        );
    }

    public function assignSession(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        WaiterSessionAssignmentService $service
    ) {
        return $this->assignmentResponse(
            $service->assignFromTable(
                $hotel,
                $outlet,
                $session,
                $request->user()
            )
        );
    }

    public function transferSession(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        WaiterSessionHandoverService $service
    ) {
        $data = $request->validate([
            'waiter_public_id' => ['required', 'ulid'],
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ]);

        Gate::authorize(
            'waiter-assignment.sessions.transfer',
            [$hotel, $outlet]
        );

        $profile = $this->findProfile(
            $hotel,
            $outlet,
            $data['waiter_public_id']
        );

        return $this->assignmentResponse(
            $service->transfer(
                $hotel,
                $outlet,
                $session,
                $profile,
                $request->user(),
                $data['reason']
            )
        );
    }

    public function assignRequest(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $serviceRequest,
        WaiterRequestAssignmentService $service
    ) {
        return $this->assignmentResponse(
            $service->assign(
                $hotel,
                $outlet,
                $serviceRequest,
                $request->user()
            )
        );
    }

    private function findProfile(
        Hotel $hotel,
        Outlet $outlet,
        string $publicId
    ): WaiterProfile {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        return WaiterProfile::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    private function assignmentResponse($assignment)
    {
        return response()->json([
            'data' => [
                'public_id' => $assignment->public_id,
                'status' => $assignment->status,
                'assigned_at' => $assignment->assigned_at,
                'ended_at' => $assignment->ended_at,
            ],
        ]);
    }
}
