<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;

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
        return $profile->tickets()
            ->unresolved()
            ->count();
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
            // Require a verified staff handover before release.
            return false;
        }

        return true;
    }
}
