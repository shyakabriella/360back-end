<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Modules\Bar\Contracts\BarOrderObligationVerifier;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;
use Illuminate\Validation\ValidationException;

class BarTicketWorkloadVerifier implements BarWorkloadVerifier
{
    public function activeTicketCount(
        BarStationProfile $profile
    ): int {
        return $profile->tickets()
            ->activePreparation()
            ->count();
    }

    public function unresolvedTicketCount(
        BarStationProfile $profile
    ): int {
        if (! app()->bound(BarOrderObligationVerifier::class)) {
            throw ValidationException::withMessages(['bar' => 'Unimported order obligations cannot be verified.']);
        }

        $unimported = app(BarOrderObligationVerifier::class)->unimportedCount($profile);
        abort_if($unimported < 0, 422);

        return $profile->tickets()->unresolved()->count() + $unimported;
    }

    public function canReleaseStaff(
        BarStaffAssignment $assignment
    ): bool {
        $profile = $assignment
            ->barStationProfile()
            ->firstOrFail();

        if ($profile->tickets()
            ->unresolved()
            ->where('assigned_to', $assignment->user_id)
            ->exists()
        ) {
            return false;
        }

        if (
            $profile->operational_status !== 'closed' &&
            in_array($assignment->assignment_role, [
                'bartender',
                'barista',
                'bar_manager',
            ], true)
        ) {
            if (! app()->bound(BarStaffEligibilityVerifier::class)) {
                return false;
            }

            $eligibility = app(BarStaffEligibilityVerifier::class);
            $station = $profile->preparationStation;
            if (! $station?->hotel || ! $station->outlet) {
                return false;
            }

            return $profile->staffAssignments()->active()->whereKeyNot($assignment->id)
                ->whereIn('assignment_role', config('bar.preparation_roles'))
                ->with('user')->get()->contains(fn (BarStaffAssignment $candidate): bool => $eligibility->isEligible(
                    $station->hotel, $station->outlet, $station, $candidate->user, $candidate->assignment_role,
                ));
        }

        return true;
    }
}
