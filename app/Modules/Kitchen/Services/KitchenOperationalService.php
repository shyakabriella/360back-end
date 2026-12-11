<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenStaffEligibilityVerifier;
use App\Modules\Kitchen\Contracts\KitchenWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class KitchenOperationalService
{
    public function __construct(
        private KitchenProfileService $profiles,
        private KitchenOperationalRules $rules,
        private KitchenStaffEligibilityVerifier $eligibility
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        User $actor,
        string $next
    ): KitchenStationProfile {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $actor, $next
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            Gate::forUser($actor)->authorize(
                'kitchen.operations.update',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $this->rules->ensureTransition(
                $profile->operational_status,
                $next
            );

            if ($profile->operational_status === $next) {
                return $profile;
            }

            if ($next === 'open') {
                $station = $profile
                    ->preparationStation()
                    ->firstOrFail();

                abort_unless(
                    $profile->isActive() &&
                    $station->status === 'active' &&
                    $outlet->fresh()?->isActive() &&
                    $this->rules->supportsStationType(
                        $station->type
                    ),
                    422,
                    'Kitchen or outlet is unavailable.'
                );

                $hasEligibleChef = $profile
                    ->staffAssignments()
                    ->active()
                    ->whereIn(
                        'assignment_role',
                        ['head_chef', 'chef']
                    )
                    ->with('user')
                    ->get()
                    ->contains(function ($assignment) use (
                        $hotel, $outlet, $station
                    ) {
                        return $assignment->user?->isActive()
                            && $this->eligibility->isEligible(
                                $hotel,
                                $outlet,
                                $station,
                                $assignment->user,
                                $assignment->assignment_role
                            );
                    });

                if (! $hasEligibleChef) {
                    throw ValidationException::withMessages([
                        'kitchen' => 'Kitchen requires an eligible chef before opening.',
                    ]);
                }
            }

            if ($next === 'closed') {
                $contract = KitchenWorkloadVerifier::class;

                if (! app()->bound($contract)) {
                    throw ValidationException::withMessages([
                        'kitchen' => 'Outstanding preparation workload cannot be verified.',
                    ]);
                }

                if (! $this->rules->canClose(
                    app($contract)
                        ->unresolvedTicketCount($profile)
                )) {
                    throw ValidationException::withMessages([
                        'kitchen' => 'Resolve outstanding preparation tickets before closing.',
                    ]);
                }
            }

            $profile->forceFill([
                'operational_status' => $next,

                'operational_status_changed_at' => now(),

                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }
}
