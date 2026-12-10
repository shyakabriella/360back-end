<?php

namespace App\Modules\WaiterAssignment\Contracts;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;

interface WaiterEligibilityVerifier
{
    public function isEligible(
        Hotel $hotel,
        Outlet $outlet,
        User $user
    ): bool;
}
