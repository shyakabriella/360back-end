<?php

namespace App\Modules\Kitchen\Services;

use App\Models\KitchenStaffAssignment;
use App\Models\KitchenStationProfile;
use App\Modules\Kitchen\Contracts\KitchenWorkloadVerifier;

class KitchenTicketWorkloadVerifier implements KitchenWorkloadVerifier
{
    public function activeTicketCount(
        KitchenStationProfile $profile
    ): int {
        return $profile->tickets()
            ->activePreparation()
            ->count();
    }

    public function unresolvedTicketCount(
        KitchenStationProfile $profile
    ): int {
        return $profile->tickets()
            ->unresolved()
            ->count();
    }

    public function canReleaseStaff(
        KitchenStaffAssignment $assignment
    ): bool {
        $profile = $assignment
            ->kitchenStationProfile()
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
                'chef',
                'head_chef',
            ], true)
        ) {
            // Require a verified staff handover before release.
            return false;
        }

        return true;
    }
}
