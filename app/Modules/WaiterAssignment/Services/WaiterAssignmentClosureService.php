<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WaiterAssignmentClosureService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function closeRequest(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request
    ): int {
        return DB::transaction(function () use (
            $hotel, $outlet, $request
        ) {
            $session = $request->customerSession()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->firstOrFail();

            [$table, $session] = $this->sessions
                ->lockContext($hotel, $outlet, $session);

            $request = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->lockForUpdate()
                ->findOrFail($request->id);

            if (! $request->isTerminal()) {
                throw ValidationException::withMessages([
                    'request' => 'Service request has not reached a terminal status.',
                ]);
            }

            $assignments = WaiterRequestAssignment::query()
                ->where('customer_session_id', $session->id)
                ->where('customer_service_request_id', $request->id)
                ->active()
                ->lockForUpdate()
                ->get();

            foreach ($assignments as $assignment) {
                $this->endRequestAssignment(
                    $hotel,
                    $outlet,
                    $assignment,
                    'Customer service request resolved'
                );
            }

            return $assignments->count();
        });
    }

    public function closeSession(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ): array {
        return DB::transaction(function () use (
            $hotel, $outlet, $session
        ) {
            [$table, $session] = $this->sessions
                ->lockContext($hotel, $outlet, $session);

            if (! $session->isTerminal()) {
                throw ValidationException::withMessages([
                    'session' => 'Customer session has not ended.',
                ]);
            }

            $unresolved = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->active()
                ->exists();

            if ($unresolved) {
                throw ValidationException::withMessages([
                    'requests' => 'Unresolved service requests require reconciliation first.',
                ]);
            }

            $requests = WaiterRequestAssignment::query()
                ->where('customer_session_id', $session->id)
                ->active()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($requests as $request) {
                $this->endRequestAssignment(
                    $hotel,
                    $outlet,
                    $request,
                    'Customer session ended'
                );
            }

            $assignments = WaiterSessionAssignment::query()
                ->where('customer_session_id', $session->id)
                ->where('outlet_id', $outlet->id)
                ->active()
                ->lockForUpdate()
                ->get();

            foreach ($assignments as $assignment) {
                $assignment->forceFill([
                    'status' => 'ended',
                    'ended_at' => now(),
                    'end_reason' => 'Customer session ended',
                ])->save();

                $this->history->record(
                    $hotel,
                    $outlet,
                    null,
                    'session_assignment_ended',
                    'session_assignment',
                    $assignment->public_id,
                    [
                        'session_public_id' => $session->public_id,
                    ],
                    'Customer session ended'
                );
            }

            return [
                'session_assignments_ended' => $assignments->count(),
                'request_assignments_ended' => $requests->count(),
            ];
        });
    }

    private function endRequestAssignment(
        Hotel $hotel,
        Outlet $outlet,
        WaiterRequestAssignment $assignment,
        string $reason
    ): void {
        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
            'end_reason' => $reason,
        ])->save();

        $this->history->record(
            $hotel,
            $outlet,
            null,
            'request_assignment_ended',
            'request_assignment',
            $assignment->public_id,
            [],
            $reason
        );
    }
}
