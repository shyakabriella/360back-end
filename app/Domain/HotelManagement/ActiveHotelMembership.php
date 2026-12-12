<?php

namespace App\Domain\HotelManagement;

use App\Models\Hotel;
use App\Models\User;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use Illuminate\Support\Facades\DB;

class ActiveHotelMembership implements HotelMembershipVerifier
{
    public function isActiveMember(Hotel $hotel, User $user): bool
    {
        return DB::table('hotel_memberships as membership')
            ->join('organization_memberships as organization_member', function ($join): void {
                $join->on('organization_member.organization_id', '=', 'membership.organization_id')
                    ->on('organization_member.user_id', '=', 'membership.user_id');
            })
            ->join('users', 'users.id', '=', 'membership.user_id')
            ->join('hotels', 'hotels.id', '=', 'membership.hotel_id')
            ->join('organizations', 'organizations.id', '=', 'membership.organization_id')
            ->where('membership.hotel_id', $hotel->getKey())
            ->where('membership.user_id', $user->getKey())
            ->where('membership.status', 'active')
            ->where('organization_member.status', 'active')
            ->where('users.status', 'active')
            ->where('hotels.status', 'active')
            ->whereNull('hotels.deleted_at')
            ->where('organizations.status', 'active')
            ->exists();
    }
}
