<?php

namespace App\Modules\ServiceRequest\Services;

use Illuminate\Validation\ValidationException;

class ServiceRequestStatusRules
{
    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'service_requests.statuses',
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
                'service_requests.transitions.'.$current,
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
                'status' => 'Invalid service request transition.',
            ]);
        }
    }

    public function requiresReason(string $status): bool
    {
        return in_array(
            $status,
            ['cancelled', 'rejected'],
            true
        );
    }

    public function canCustomerWithdraw(
        string $status
    ): bool {
        return $status === 'pending';
    }

    public function isTerminal(string $status): bool
    {
        return in_array(
            $status,
            config(
                'service_requests.terminal_statuses',
                []
            ),
            true
        );
    }
}
