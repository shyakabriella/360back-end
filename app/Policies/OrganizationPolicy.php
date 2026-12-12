<?php

namespace App\Policies;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrganizationPolicy
{
    public function __construct(private TenantAccess $access) {}

    public function create(User $user): bool
    {
        return $this->access->platform($user, 'organizations.create');
    }

    public function manage(User $user, Organization $organization, string $permission): Response
    {
        if ($organization->status === 'suspended' && ! in_array($permission, ['organizations.view', 'organizations.activate', 'organizations.suspend'], true)) {
            return $this->access->organization($user, $organization, 'organizations.view')->denied()
                ? Response::denyAsNotFound() : Response::deny('The organization is suspended.');
        }

        return $this->access->organization($user, $organization, $permission);
    }
}
