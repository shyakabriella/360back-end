<?php

namespace App\Modules\Bar\Services;

use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterSessionAssignment;
use App\Modules\CustomerSession\Services\SessionApprovalService;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;

class BarWaiterResponsibility
{
    public function __construct(private ?WaiterEligibilityVerifier $eligibility = null) {}

    /** The Order adapter must supply the authoritative order's customer session. */
    public function canCollect(Hotel $hotel, Outlet $outlet, CustomerSession $session, User $waiter): bool
    {
        if ($this->eligibility === null || $session->hotel_id !== $hotel->id || $session->outlet_id !== $outlet->id) {
            return false;
        }

        $locking = DB::transactionLevel() > 0;
        if ($locking) {
            [, $session] = app(SessionApprovalService::class)->lockContext($hotel, $outlet, $session);
        } else {
            $session = $session->fresh();
        }

        if (! $session?->isLive() || ! $outlet->fresh()?->isActive() || ! $waiter->fresh()?->isActive()) {
            return false;
        }

        $assignment = WaiterSessionAssignment::query()->active()->where('customer_session_id', $session->id)
            ->where('outlet_id', $outlet->id)->when($locking, fn ($query) => $query->lockForUpdate())->first();
        $profile = $assignment?->waiterProfile()->active()->where('hotel_id', $hotel->id)->where('outlet_id', $outlet->id)
            ->where('user_id', $waiter->id)->whereIn('availability_status', ['available', 'busy'])
            ->when($locking, fn ($query) => $query->lockForUpdate())->first();

        return $profile !== null && $this->eligibility->isEligible($hotel, $outlet, $waiter);
    }
}
