<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\CustomerSession\Contracts\SessionFinancialVerifier;
use App\Modules\Table\Services\TableLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionLifecycleService
{
    public function __construct(
        private SessionApprovalService $approval,
        private SessionStatusRules $rules,
        private TableLifecycleService $tables
    ) {}

    public function requestPayment(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor
    ): CustomerSession {
        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor
        ) {
            [$table, $session] = $this->approval->lockContext(
                $hotel, $outlet, $session
            );

            if ($session->status === 'payment_pending') {
                return $session;
            }

            $this->rules->ensureTransition(
                $session->status,
                'payment_pending'
            );

            $session->forceFill([
                'status' => 'payment_pending',
                'payment_requested_at' => now(),
                'last_activity_at' => now(),
            ])->save();

            $session->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'payment_requested',
                'previous_status' => 'active',
                'new_status' => 'payment_pending',
            ]);

            return $session->fresh();
        });
    }

    public function close(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor,
        string $status,
        string $reason
    ): CustomerSession {
        if (
            ! in_array($status, ['completed', 'cancelled'], true) ||
            blank($reason) ||
            mb_strlen($reason) > 1000
        ) {
            throw ValidationException::withMessages([
                'session' => 'Invalid closure request.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor, $status, $reason
        ) {
            [$table, $session] = $this->approval->lockContext(
                $hotel, $outlet, $session
            );

            if (! $session->isLive()) {
                throw ValidationException::withMessages([
                    'session' => 'Only live visits can be closed here.',
                ]);
            }

            $this->rules->ensureTransition(
                $session->status, $status
            );

            if (! app()->bound(SessionFinancialVerifier::class)) {
                throw ValidationException::withMessages([
                    'session' => 'Financial clearance is unavailable.',
                ]);
            }

            $verifier = app(SessionFinancialVerifier::class);

            $allowed = $status === 'completed'
                ? $verifier->canComplete($session)
                : $verifier->canCancel($session);

            if (! $allowed) {
                throw ValidationException::withMessages([
                    'session' => 'Outstanding financial obligations must be resolved.',
                ]);
            }

            if ($table->service_status !== 'occupied') {
                throw ValidationException::withMessages([
                    'table' => 'Table occupancy is inconsistent.',
                ]);
            }

            $previous = $session->status;

            $session->forceFill([
                'status' => $status,
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'closure_reason' => $reason,
            ])->save();

            $session->participants()->update([
                'status' => 'revoked',
                'revoked_at' => now(),
            ]);

            $table->service_status = 'cleaning';
            $table->save();

            $this->tables->recordHistory(
                $table,
                $actor,
                'occupied',
                'cleaning',
                'service',
                'Customer session closed'
            );

            $session->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'session_'.$status,
                'previous_status' => $previous,
                'new_status' => $status,
                'reason' => $reason,
            ]);

            return $session->fresh();
        });
    }
}
