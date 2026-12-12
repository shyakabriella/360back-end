<?php

namespace App\Policies;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HotelPolicy
{
    public function __construct(private TenantAccess $access) {}

    public function manage(User $user, Hotel $hotel, string $permission): Response
    {
        return $this->access->hotel($user, $hotel, $permission, in_array($permission, [
            'hotels.activate', 'hotels.suspend', 'hotels.delete', 'hotels.restore',
        ], true));
    }
}
