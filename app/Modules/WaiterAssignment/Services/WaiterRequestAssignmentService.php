<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\CustomerServiceRequest;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WaiterRequestAssignmentService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private WaiterCoverageRules $coverage,
        private WaiterEligibilityVerifier $eligibility,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function assign(
        Hotel $hotel,
        Outlet $outlet,
        CustomerServiceRequest $request,
        User $actor
    ): WaiterRequestAssignment {
        return DB::transaction(function () use (
            $hotel, $outlet, $request, $actor
        ) {
            $session = $request->customerSession()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->firstOrFail();

            [$table, $session] =
                $this->sessions->lockContext(
                    $hotel, $outlet, $session
                );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.requests.assign',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $request = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->lockForUpdate()
                ->findOrFail($request->id);

            if (
                ! $session->isLive() ||
                ! $request->isActive()
            ) {
                throw ValidationException::withMessages([
                    'request' => 'Only unresolved requests from live visits can be assigned.',
                ]);
            }

            $sessionAssignment =
                WaiterSessionAssignment::query()
                    ->where(
                        'customer_session_id',
                        $session->id
                    )
                    ->where('outlet_id', $outlet->id)
                    ->active()
                    ->lockForUpdate()
                    ->first();

            if (! $sessionAssignment) {
                throw ValidationException::withMessages([
                    'waiter' => 'Customer visit has no responsible waiter.',
                ]);
            }

            $profile = $sessionAssignment
                ->waiterProfile;

            if (
                ! $profile ||
                ! $this->coverage->canCover(
                    $profile,
                    $hotel->id,
                    $outlet->id
                ) ||
                ! $profile->user?->isActive() ||
                ! $this->eligibility->isEligible(
                    $hotel,
                    $outlet,
                    $profile->user
                )
            ) {
                throw ValidationException::withMessages([
                    'waiter' => 'Assigned waiter is no longer eligible.',
                ]);
            }

            $existing = WaiterRequestAssignment::query()
                ->where(
                    'customer_service_request_id',
                    $request->id
                )
                ->active()
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (
                    (int) $existing->waiter_session_assignment_id
                        !== (int) $sessionAssignment->id
                ) {
                    throw ValidationException::withMessages([
                        'request' => 'Existing assignment requires controlled transfer.',
                    ]);
                }

                return $existing;
            }

            $assignment = new WaiterRequestAssignment;

            $assignment->forceFill([
                'customer_session_id' => $session->id,

                'customer_service_request_id' => $request->id,

                'waiter_session_assignment_id' => $sessionAssignment->id,

                'status' => 'active',

                'assigned_by' => $actor->id,

                'assigned_at' => now(),
            ])->save();

            $this->history->record(
                $hotel,
                $outlet,
                $actor,
                'service_request_assigned',
                'request_assignment',
                $assignment->public_id,
                [
                    'request_public_id' => $request->public_id,

                    'waiter_public_id' => $profile->public_id,
                ]
            );

            return $assignment->fresh();
        });
    }
}
