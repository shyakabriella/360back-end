<?php

namespace App\Modules\Bar\Policies;

use App\Models\BarStationProfile;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Services\BarOperationalRules;
use Illuminate\Support\Facades\Gate;

class BarTicketAuthorization
{
    public function __construct(
        private BarStaffEligibilityVerifier $eligibility,
        private BarOperationalRules $rules
    ) {}

    public function authorize(
        User $actor,
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        string $permission,
        array $allowedRoles
    ): void {
        $station = $profile
            ->preparationStation()
            ->firstOrFail();

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id &&
            (int) $station->hotel_id === (int) $hotel->id &&
            (int) $station->outlet_id === (int) $outlet->id,
            404
        );

        $actor = $actor->fresh();

        abort_unless(
            $actor && $actor->isActive(),
            403
        );

        Gate::forUser($actor)->authorize(
            $permission,
            [$hotel, $outlet]
        );

        abort_unless(
            $profile->isActive() &&
            $station->status === 'active' &&
            $this->rules->supportsStationType(
                (string) $station->type
            ),
            422,
            'Bar preparation station is unavailable.'
        );

        $assignment = $profile
            ->staffAssignments()
            ->active()
            ->where('user_id', $actor->id)
            ->whereIn('assignment_role', $allowedRoles)
            ->first();

        abort_unless(
            $assignment &&
            $this->eligibility->isEligible(
                $hotel,
                $outlet,
                $station,
                $actor,
                $assignment->assignment_role
            ),
            403
        );
    }
}
