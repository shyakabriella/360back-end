<?php

namespace App\Policies;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\User;

class PermissionPolicy
{
    public function __construct(private TenantAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->platform($user, 'permissions.view');
    }
}
