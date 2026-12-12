<?php

namespace App\Modules\ServiceTime\Policies;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use Illuminate\Support\Facades\DB;

final class TenantServiceTimeAccess implements ServiceTimeAccess
{
    public function hotel(User $user, string $hotelPublicId, string $permission): int
    {
        abort_unless($user->isActive() && class_exists(Hotel::class) && class_exists(TenantAccess::class), 403);
        $hotel = Hotel::query()->where('public_id', $hotelPublicId)->where('status', 'active')->firstOrFail();
        $access = app(TenantAccess::class);
        $access->hotel($user, $hotel, $permission)->authorize();
        abort_unless($hotel->organization->status === 'active' && DB::table('hotel_memberships as employment')
            ->join('organization_memberships as membership', function ($join): void {
                $join->on('membership.organization_id', '=', 'employment.organization_id')
                    ->on('membership.user_id', '=', 'employment.user_id');
            })
            ->where('employment.hotel_id', $hotel->id)->where('employment.organization_id', $hotel->organization_id)
            ->where('employment.user_id', $user->id)->where('employment.status', 'active')
            ->where('membership.status', 'active')->exists(), 403);

        return $hotel->id;
    }

    public function platform(User $user, string $permission): void
    {
        abort_unless($user->isActive() && class_exists(TenantAccess::class) && app(TenantAccess::class)->platform($user, $permission), 403);
    }
}
