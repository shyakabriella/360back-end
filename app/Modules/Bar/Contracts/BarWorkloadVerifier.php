<?php

namespace App\Modules\Bar\Contracts;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;

interface BarWorkloadVerifier
{
    public function activeTicketCount(
        BarStationProfile $profile
    ): int;

    public function unresolvedTicketCount(
        BarStationProfile $profile
    ): int;

    public function canReleaseStaff(
        BarStaffAssignment $assignment
    ): bool;
}
