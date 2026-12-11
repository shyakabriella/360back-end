<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BarOperationalService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarOperationalRules $rules,
        private BarStaffEligibilityVerifier $eligibility
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        User $actor,
        string $next
    ): BarStationProfile {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $actor, $next
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            $actor = $actor->fresh();

            abort_unless(
                $actor && $actor->isActive(),
                403
            );

            Gate::forUser($actor)->authorize(
                'bar.operations.update',
                [$hotel, $outlet]
            );

            $this->rules->ensureTransition(
                $profile->operational_status,
                $next
            );

            if ($profile->operational_status === $next) {
                return $profile;
            }

            if ($next !== 'closed') {
                abort_unless($profile->isActive() && $profile->preparationStation->status === 'active'
                    && $outlet->fresh()?->isActive(), 422);
            }

            if ($next === 'open') {
                $station = $profile
                    ->preparationStation()
                    ->firstOrFail();

                abort_unless(
                    $profile->isActive() &&
                    $station->status === 'active' &&
                    $outlet->fresh()?->isActive() &&
                    array_key_exists($station->type, config('outlets.station_types', [])) &&
                    $this->rules->supportsStationType(
                        (string) $station->type
                    ),
                    422,
                    'Bar or outlet is unavailable.'
                );

                $hasEligibleEmployee = $profile
                    ->staffAssignments()
                    ->active()
                    ->whereIn(
                        'assignment_role',
                        config('bar.preparation_roles', [])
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

                if (! $hasEligibleEmployee) {
                    throw ValidationException::withMessages([
                        'bar' => 'An eligible bartender or barista is required.',
                    ]);
                }
            }

            if ($next === 'closed') {
                $workload = app()->bound(BarWorkloadVerifier::class) ? app(BarWorkloadVerifier::class) : app(BarTicketWorkloadVerifier::class);

                if (! $this->rules->canClose($workload->unresolvedTicketCount($profile))) {
                    throw ValidationException::withMessages([
                        'bar' => 'Resolve outstanding beverage tickets first.',
                    ]);
                }
            }

            $previous = $profile->operational_status;
            $profile->forceFill([
                'operational_status' => $next,

                'operational_status_changed_at' => now(),

                'updated_by' => $actor->id,
            ])->save();

            BarAudit::operation($profile, 'operational_status_changed', $actor, $profile->public_id,
                ['status' => $previous], ['status' => $next]);

            return $profile->fresh();
        });
    }
}
