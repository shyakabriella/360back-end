<?php

namespace App\Modules\Cashier\Policies;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

class CashierAccess
{
    public function __construct(private Container $container)
    {
    }

    public function outlet(User $actor, string $hotelPublicId, string $outletPublicId, string $permission): Outlet
    {
        abort_unless(class_exists(Hotel::class) && class_exists(TenantAccess::class), 503, 'Hotel authority is unavailable.');

        $hotel = Hotel::query()->where('public_id', $hotelPublicId)->where('status', 'active')->firstOrFail();
        $outlet = Outlet::query()->where('hotel_id', $hotel->id)->where('public_id', $outletPublicId)->firstOrFail();
        $outlet->setRelation('hotel', $hotel);
        $this->authorize($actor, $outlet, $permission);

        return $outlet;
    }

    public function authorize(User $actor, Outlet $outlet, string $permission): void
    {
        abort_unless($actor->fresh()?->isActive(), 403);
        $hotel = $outlet->hotel;
        $this->container->make(TenantAccess::class)->hotel($actor, $hotel, $permission)->authorize();

        abort_unless(DB::table('hotel_memberships as employment')
            ->join('organization_memberships as membership', function ($join): void {
                $join->on('membership.organization_id', '=', 'employment.organization_id')
                    ->on('membership.user_id', '=', 'employment.user_id');
            })
            ->where('employment.hotel_id', $hotel->id)->where('employment.organization_id', $hotel->organization_id)
            ->where('employment.user_id', $actor->id)->where('employment.status', 'active')
            ->where('membership.status', 'active')->exists(), 403);

        $membership = $outlet->memberships()->where('user_id', $actor->id)
            ->where('status', 'active')->whereNull('ended_at');

        if ($permission === 'cashier.shifts.operate') {
            $membership->where('assignment_type', 'cashier');
            if ($outlet->department_id !== null) {
                abort_unless($outlet->department()->where('hotel_id', $hotel->id)
                    ->where('status', 'active')->whereHas('memberships', fn ($query) => $query
                    ->where('user_id', $actor->id)->where('status', 'active')->whereNull('ended_at'))->exists(), 403);
            }
        }

        abort_unless($membership->exists(), 403);
    }
}
