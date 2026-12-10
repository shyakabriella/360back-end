<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WaiterSessionHandoverService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private WaiterProfileService $profiles,
        private WaiterCoverageRules $coverage,
        private WaiterEligibilityVerifier $eligibility,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function transfer(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        WaiterProfile $replacement,
        User $actor,
        string $reason
    ): WaiterSessionAssignment {
        $reason = trim($reason);

        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A valid handover reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $session,
            $replacement, $actor, $reason
        ) {
            [$table, $session] = $this->sessions
                ->lockContext($hotel, $outlet, $session);

            Gate::forUser($actor)->authorize(
                'waiter-assignment.sessions.transfer',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            if (
                ! $session->isLive() ||
                $table->service_status !== 'occupied'
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Only live visits can be transferred.',
                ]);
            }

            $current = WaiterSessionAssignment::query()
                ->where('customer_session_id', $session->id)
                ->where('outlet_id', $outlet->id)
                ->active()
                ->lockForUpdate()
                ->firstOrFail();

            $replacement = $this->profiles->lockProfile(
                $hotel,
                $outlet,
                $replacement
            );

            $waiter = $replacement->user()->firstOrFail();

            abort_unless(
                $waiter->isActive() &&
                $this->eligibility->isEligible(
                    $hotel, $outlet, $waiter
                ) &&
                $this->coverage->canCover(
                    $replacement,
                    $hotel->id,
                    $outlet->id
                ),
                403
            );

            if (
                (int) $current->waiter_profile_id ===
                (int) $replacement->id
            ) {
                return $current;
            }

            $hasCoverage = WaiterTableAssignment::query()
                ->where('outlet_id', $outlet->id)
                ->where('outlet_table_id', $table->id)
                ->where('waiter_profile_id', $replacement->id)
                ->active()
                ->whereIn(
                    'assignment_type',
                    config('waiter_assignment.allow_backup_waiters')
                        ? ['primary', 'backup']
                        : ['primary']
                )
                ->exists();

            if (! $hasCoverage) {
                throw ValidationException::withMessages([
                    'waiter' => 'Replacement must have authorized table coverage.',
                ]);
            }

            $requests = CustomerServiceRequest::query()
                ->where('customer_session_id', $session->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $activeAssignments = WaiterRequestAssignment::query()
                ->where('customer_session_id', $session->id)
                ->active()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($activeAssignments->contains(
                fn ($assignment) => (int) $assignment->waiter_session_assignment_id
                        !== (int) $current->id
            )) {
                throw ValidationException::withMessages([
                    'assignment' => 'Inconsistent request responsibility requires reconciliation.',
                ]);
            }

            if ($requests->contains(
                fn ($request) => $request->isActive()
            )) {
                Gate::forUser($actor)->authorize(
                    'waiter-assignment.requests.transfer',
                    [$hotel, $outlet]
                );
            }

            $timestamp = now();

            foreach ($activeAssignments as $assignment) {
                $assignment->forceFill([
                    'status' => 'ended',
                    'ended_at' => $timestamp,
                    'ended_by' => $actor->id,
                    'end_reason' => $reason,
                ])->save();
            }

            $current->forceFill([
                'status' => 'ended',
                'ended_at' => $timestamp,
                'ended_by' => $actor->id,
                'end_reason' => $reason,
            ])->save();

            $next = new WaiterSessionAssignment;

            $next->forceFill([
                'outlet_id' => $outlet->id,
                'customer_session_id' => $session->id,
                'waiter_profile_id' => $replacement->id,
                'assignment_source' => 'handover',
                'status' => 'active',
                'assigned_by' => $actor->id,
                'assigned_at' => $timestamp,
                'assignment_reason' => $reason,
            ])->save();

            $transferred = 0;

            foreach ($requests as $request) {
                if (! $request->isActive()) {
                    continue;
                }

                $assignment = new WaiterRequestAssignment;

                $assignment->forceFill([
                    'customer_session_id' => $session->id,
                    'customer_service_request_id' => $request->id,
                    'waiter_session_assignment_id' => $next->id,
                    'status' => 'active',
                    'assigned_by' => $actor->id,
                    'assigned_at' => $timestamp,
                ])->save();

                $this->history->record(
                    $hotel,
                    $outlet,
                    $actor,
                    'request_transferred',
                    'request_assignment',
                    $assignment->public_id,
                    [
                        'request_public_id' => $request->public_id,
                        'new_session_assignment_public_id' => $next->public_id,
                    ],
                    $reason
                );

                $transferred++;
            }

            $replacement->forceFill([
                'last_assigned_at' => $timestamp,
            ])->save();

            $this->history->record(
                $hotel,
                $outlet,
                $actor,
                'session_transferred',
                'session_assignment',
                $next->public_id,
                [
                    'previous_assignment_public_id' => $current->public_id,
                    'replacement_public_id' => $replacement->public_id,
                    'transferred_requests' => $transferred,
                ],
                $reason
            );

            return $next->fresh();
        });
    }
}
