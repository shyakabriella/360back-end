<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\WaiterProfile;

class WaiterCoverageRules
{
    public function __construct(
        private WaiterAvailabilityRules $availability
    ) {}

    public function canCover(
        WaiterProfile $profile,
        int $hotelId,
        int $outletId
    ): bool {
        return $profile->id !== null
            && (int) $profile->hotel_id === $hotelId
            && (int) $profile->outlet_id === $outletId
            && $this->availability
                ->canServeExistingAssignment($profile);
    }

    public function choose(
        ?WaiterProfile $primary,
        ?WaiterProfile $backup,
        int $hotelId,
        int $outletId
    ): ?WaiterProfile {
        if (
            $primary &&
            $this->canCover(
                $primary, $hotelId, $outletId
            )
        ) {
            return $primary;
        }

        if (
            $backup &&
            config('waiter_assignment.allow_backup_waiters') &&
            $this->canCover(
                $backup, $hotelId, $outletId
            )
        ) {
            return $backup;
        }

        return null;
    }
}
