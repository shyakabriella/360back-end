<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WaiterProfileLifecycleService
{
    public function __construct(
        private WaiterProfileService $profiles,
        private WaiterEligibilityVerifier $eligibility,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        User $actor,
        string $status,
        string $reason
    ): WaiterProfile {
        $reason = trim($reason);

        if (
            ! in_array($status, ['active', 'inactive'], true) ||
            blank($reason) ||
            mb_strlen($reason) > 1000
        ) {
            throw ValidationException::withMessages([
                'status' => 'Invalid status or missing reason.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $actor, $status, $reason
        ) {
            $outlet = $this->profiles->lockOutlet(
                $hotel, $outlet
            );

            $permission = $status === 'active'
                ? 'waiter-assignment.profiles.activate'
                : 'waiter-assignment.profiles.deactivate';

            Gate::forUser($actor)->authorize(
                $permission,
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            if ($profile->status === $status) {
                return $profile;
            }

            if (
                $profile->tableAssignments()->active()->exists() ||
                $profile->sessionAssignments()->active()->exists()
            ) {
                throw ValidationException::withMessages([
                    'profile' => 'Active responsibilities require handover first.',
                ]);
            }

            if ($status === 'active') {
                $waiter = $profile->user()->firstOrFail();

                abort_unless(
                    $outlet->isActive() &&
                    $waiter->isActive() &&
                    $this->eligibility->isEligible(
                        $hotel, $outlet, $waiter
                    ),
                    403
                );
            }

            $previous = $profile->status;

            $profile->forceFill([
                'status' => $status,
                'availability_status' => 'off_duty',
                'availability_changed_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            $this->history->record(
                $hotel,
                $outlet,
                $actor,
                'profile_status_changed',
                'waiter_profile',
                $profile->public_id,
                [
                    'previous_status' => $previous,
                    'new_status' => $status,
                ],
                $reason
            );

            return $profile->fresh();
        });
    }
}
