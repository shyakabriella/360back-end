<?php

namespace App\Modules\Kitchen\Contracts;

use App\Models\KitchenStaffAssignment;
use App\Models\KitchenStationProfile;

interface KitchenWorkloadVerifier
{
    public function activeTicketCount(
        KitchenStationProfile $profile
    ): int;

    public function unresolvedTicketCount(
        KitchenStationProfile $profile
    ): int;

    public function canReleaseStaff(
        KitchenStaffAssignment $assignment
    ): bool;
}
