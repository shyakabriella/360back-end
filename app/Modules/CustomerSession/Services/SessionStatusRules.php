<?php

namespace App\Modules\CustomerSession\Services;

use Illuminate\Validation\ValidationException;

class SessionStatusRules
{
    public function canTransition(
        string $current,
        string $next
    ): bool {
        $statuses = config(
            'customer_sessions.statuses',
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
                'customer_sessions.transitions.'.$current,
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
                'status' => 'Invalid customer session transition.',
            ]);
        }
    }

    public function occupiesTable(string $status): bool
    {
        return in_array(
            $status,
            ['active', 'payment_pending'],
            true
        );
    }

    public function canRequestService(
        string $status
    ): bool {
        return $status === 'active';
    }

    public function canRequestPayment(
        string $status
    ): bool {
        return in_array(
            $status,
            ['active', 'payment_pending'],
            true
        );
    }

    public function canAutomaticallyExpire(
        string $status
    ): bool {
        return $status === 'pending';
    }

    public function requiresFinancialClearance(
        string $current,
        string $next
    ): bool {
        return $this->occupiesTable($current)
            && in_array(
                $next,
                ['completed', 'cancelled'],
                true
            );
    }
}
