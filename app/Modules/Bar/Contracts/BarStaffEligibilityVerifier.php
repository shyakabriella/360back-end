<?php

namespace App\Modules\Bar\Contracts;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;

interface BarStaffEligibilityVerifier
{
    public function isEligible(
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        User $user,
        string $role
    ): bool;
}
