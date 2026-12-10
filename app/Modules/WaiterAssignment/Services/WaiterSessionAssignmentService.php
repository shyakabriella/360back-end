<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterSessionAssignment;
use App\Models\WaiterTableAssignment;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WaiterSessionAssignmentService
{
    public function __construct(
        private SessionApprovalService $sessions,
        private WaiterCoverageRules $coverage,
        private WaiterEligibilityVerifier $eligibility,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function assignFromTable(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor
    ): WaiterSessionAssignment {
        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor
        ) {
            [$table, $session] =
                $this->sessions->lockContext(
                    $hotel, $outlet, $session
                );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.sessions.assign',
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
                    'session' => 'Only active customer visits can be assigned.',
                ]);
            }

            $existing = WaiterSessionAssignment::query()
                ->where('customer_session_id', $session->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! $this->isEligible(
                    $hotel,
                    $outlet,
                    $existing->waiterProfile
                )) {
                    throw ValidationException::withMessages([
                        'waiter' => 'Existing responsibility requires handover.',
                    ]);
                }

                return $existing;
            }

            $assignments = WaiterTableAssignment::query()
                ->where('outlet_id', $outlet->id)
                ->where('outlet_table_id', $table->id)
                ->active()
                ->with('waiterProfile.user')
                ->lockForUpdate()
                ->get();

            $primary = $assignments
                ->firstWhere('assignment_type', 'primary')
                ?->waiterProfile;

            $backup = $assignments
                ->firstWhere('assignment_type', 'backup')
                ?->waiterProfile;

            if (! $this->isEligible(
                $hotel, $outlet, $primary
            )) {
                $primary = null;
            }

            if (! $this->isEligible(
                $hotel, $outlet, $backup
            )) {
                $backup = null;
            }

            $selected = $this->coverage->choose(
                $primary,
                $backup,
                $hotel->id,
                $outlet->id
            );

            if (! $selected) {
                throw ValidationException::withMessages([
                    'waiter' => 'No eligible table waiter can serve this visit.',
                ]);
            }

            $source = $primary &&
                (int) $primary->id === (int) $selected->id
                    ? 'primary_table'
                    : 'backup_table';

            $assignment = new WaiterSessionAssignment;

            $assignment->forceFill([
                'outlet_id' => $outlet->id,

                'customer_session_id' => $session->id,

                'waiter_profile_id' => $selected->id,

                'assignment_source' => $source,

                'status' => 'active',

                'assigned_by' => $actor->id,

                'assigned_at' => now(),

                'assignment_reason' => 'Allocated from existing table responsibility',
            ])->save();

            $this->history->record(
                $hotel,
                $outlet,
                $actor,
                'session_assigned',
                'session_assignment',
                $assignment->public_id,
                [
                    'session_public_id' => $session->public_id,

                    'waiter_public_id' => $selected->public_id,

                    'source' => $source,
                ]
            );

            return $assignment->fresh();
        });
    }

    private function isEligible(
        Hotel $hotel,
        Outlet $outlet,
        ?WaiterProfile $profile
    ): bool {
        return $profile !== null
            && $this->coverage->canCover(
                $profile,
                $hotel->id,
                $outlet->id
            )
            && $profile->user?->isActive()
            && $this->eligibility->isEligible(
                $hotel,
                $outlet,
                $profile->user
            );
    }
}
