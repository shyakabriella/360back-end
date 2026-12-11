<?php

namespace App\Modules\Kitchen\Policies;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenStaffEligibilityVerifier;
use Illuminate\Support\Facades\Gate;

class KitchenTicketAuthorization
{
    public function __construct(
        private KitchenStaffEligibilityVerifier $eligibility
    ) {}

    public function authorize(
        User $actor,
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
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
