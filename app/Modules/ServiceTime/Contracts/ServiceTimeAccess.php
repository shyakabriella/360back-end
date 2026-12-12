<?php

namespace App\Modules\ServiceTime\Contracts;

use App\Models\User;

interface ServiceTimeAccess
{
    public function hotel(User $user, string $hotelPublicId, string $permission): int;

    public function platform(User $user, string $permission): void;
}
