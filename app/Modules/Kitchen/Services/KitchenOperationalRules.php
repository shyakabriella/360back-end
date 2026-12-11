<?php

namespace App\Modules\Kitchen\Services;

use App\Models\KitchenStationProfile;
use Illuminate\Validation\ValidationException;

class KitchenOperationalRules
{
    public function supportsStationType(
        string $type
    ): bool {
        return in_array(
            $type,
            config('kitchen.supported_station_types', []),
            true
        );
    }

    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'kitchen.operational_statuses',
            []
        );

        if (
            ! in_array($current, $statuses, true) ||
            ! in_array($next, $statuses, true)
        ) {
            return false;
        }

        if ($current === $next) {
            return true;
        }

        return in_array(
            $next,
            config(
                'kitchen.operational_transitions.'.$current,
                []
            ),
            true
        );
    }

    public function ensureTransition(
        string $current,
        string $next
    ): void {
        if (! $this->canTransition($current, $next)) {
            throw ValidationException::withMessages([
                'operational_status' => 'Invalid kitchen operational transition.',
            ]);
        }
    }

    public function canClose(
        int $unresolvedTickets
    ): bool {
        return $unresolvedTickets === 0;
    }

    public function remainingCapacity(
        KitchenStationProfile $profile,
        int $activeTickets
    ): int {
        if (
            ! $profile->isOpen() ||
            $activeTickets < 0
        ) {
            return 0;
        }

        return max(
            0,
            $profile->maximum_concurrent_tickets
                - $activeTickets
        );
    }

    public function validPreparationMinutes(
        int $minutes
    ): bool {
        return $minutes >= config(
            'kitchen.limits.minimum_preparation_minutes',
            1
        )
            && $minutes <= config(
                'kitchen.limits.maximum_preparation_minutes',
                480
            );
    }

    public function validStaffRole(
        string $role
    ): bool {
        return in_array(
            $role,
            config('kitchen.staff_roles', []),
            true
        );
    }
}
