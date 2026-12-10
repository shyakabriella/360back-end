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

class WaiterAvailabilityService
{
    public function __construct(
        private WaiterProfileService $profiles,
        private WaiterAvailabilityRules $rules,
        private WaiterEligibilityVerifier $eligibility
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        User $actor,
        string $next
    ): WaiterProfile {
        return DB::transaction(function () use (
            $hotel, $outlet,
            $profile, $actor, $next
        ) {
            $outlet = $this->profiles->lockOutlet(
                $hotel, $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.availability.update',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            $this->rules->ensureTransition(
                $profile->availability_status,
                $next
            );

            if ($profile->availability_status === $next) {
                return $profile;
            }

            if (
                in_array($next, ['available', 'busy'], true)
            ) {
                $waiter = $profile->user()->firstOrFail();

                abort_unless(
                    $profile->isActive() &&
                    $outlet->isActive() &&
                    $waiter->isActive() &&
                    $this->eligibility->isEligible(
                        $hotel,
                        $outlet,
                        $waiter
                    ),
                    403
                );
            }

            if (
                $this->rules->requiresCoverageCheck($next) &&
                $profile->tableAssignments()
                    ->active()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'availability_status' => 'Transfer or end active table assignments first.',
                ]);
            }

            if (
                $this->rules->requiresCoverageCheck($next) &&
                $profile->sessionAssignments()
                    ->active()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'availability_status' => 'Transfer or end active customer visits first.',
                ]);
            }

            $profile->forceFill([
                'availability_status' => $next,
                'availability_changed_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }
}
