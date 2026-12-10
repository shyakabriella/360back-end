<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\WaiterProfile;
use Illuminate\Validation\ValidationException;

class WaiterAvailabilityRules
{
    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'waiter_assignment.availability_statuses',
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
                'waiter_assignment.availability_transitions.'.$current,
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
                'availability_status' => 'Invalid waiter availability transition.',
            ]);
        }
    }

    public function canReceiveAssignment(
        WaiterProfile $profile,
        int $assignedTables,
        bool $automatic = false
    ): bool {
        return $profile->canReceiveNewTable(
            $assignedTables
        )
            && (
                ! $automatic ||
                $profile->automatic_assignment_enabled
            );
    }

    public function canServeExistingAssignment(
        WaiterProfile $profile
    ): bool {
        return $profile->isActive()
            && in_array(
                $profile->availability_status,
                ['available', 'busy'],
                true
            );
    }

    public function requiresCoverageCheck(
        string $next
    ): bool {
        return in_array(
            $next,
            ['on_break', 'off_duty'],
            true
        );
    }
}
