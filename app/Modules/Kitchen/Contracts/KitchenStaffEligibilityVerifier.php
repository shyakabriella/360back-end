<?php

namespace App\Modules\Kitchen\Contracts;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;

interface KitchenStaffEligibilityVerifier
{
    public function isEligible(
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        User $user,
        string $role
    ): bool;
}
