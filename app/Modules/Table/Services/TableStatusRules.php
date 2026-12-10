<?php

namespace App\Modules\Table\Services;

use Illuminate\Validation\ValidationException;

class TableStatusRules
{
    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'outlet_tables.service_statuses',
            []
        );

        if (
            ! array_key_exists($current, $statuses) ||
            ! array_key_exists($next, $statuses)
        ) {
            return false;
        }

        if ($current === $next) {
            return true;
        }

        return in_array(
            $next,
            config(
                'outlet_tables.service_transitions.'.$current,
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
                'service_status' => 'Invalid table status transition.',
            ]);
        }
    }

    public function canDeactivate(
        string $serviceStatus
    ): bool {
        return in_array(
            $serviceStatus,
            ['available', 'out_of_service'],
            true
        );
    }
}
