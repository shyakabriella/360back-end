<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use Illuminate\Validation\ValidationException;

class BarOperationalRules
{
    public function supportsStationType(
        string $type
    ): bool {
        return in_array(
            $type,
            config('bar.supported_station_types', []),
            true
        );
    }

    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'bar.operational_statuses',
            []
        );

        if (
            ! in_array($current, $statuses, true) ||
            ! in_array($next, $statuses, true)
        ) {
            return false;
        }

        return $current === $next
            || in_array(
                $next,
                config(
                    'bar.operational_transitions.'.$current,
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
                'operational_status' => 'Invalid bar operational transition.',
            ]);
        }
    }

    public function canClose(
        int $unresolvedTickets
    ): bool {
        return $unresolvedTickets === 0;
    }

    public function remainingCapacity(
        BarStationProfile $profile,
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
            'bar.limits.minimum_preparation_minutes',
            1
        )
            && $minutes <= config(
                'bar.limits.maximum_preparation_minutes',
                120
            );
    }

    public function validStaffRole(
        string $role
    ): bool {
        return in_array(
            $role,
            config('bar.staff_roles', []),
            true
        );
    }
}
