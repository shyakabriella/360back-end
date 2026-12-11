<?php

namespace App\Modules\Bar\Policies;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Services\BarOperationalRules;
use Illuminate\Support\Facades\DB;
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
        array $allowedRoles,
        ?BarTicket $ticket = null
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

        $actor = User::query()->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->find($actor->id);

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
            $outlet->fresh()?->isActive() &&
            $station->status === 'active' &&
            array_key_exists($station->type, config('outlets.station_types', [])) &&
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

        abort_unless(
            $ticket === null || $ticket->assigned_to === $actor->id ||
            ($ticket->assigned_to === null && $ticket->status === 'pending' && $permission === 'bar.tickets.accept') ||
            ($assignment->isManager() && Gate::forUser($actor)->allows('bar.tickets.view-all', [$hotel, $outlet])),
            403
        );
    }
}
