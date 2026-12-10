<?php

namespace App\Modules\Department\Contracts;

use App\Models\Hotel;
use App\Models\User;

interface HotelMembershipVerifier
{
    public function isActiveMember(
        Hotel $hotel,
        User $user
    ): bool;
}
