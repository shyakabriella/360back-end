<?php

namespace App\Modules\CustomerSession\Services;

use App\Models\CustomerSession;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;
use App\Models\User;
use App\Modules\CustomerSession\Events\CustomerSessionClosed;
use App\Modules\QrCode\Services\PublicQrResolver;
use App\Modules\Table\Services\TableLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SessionApprovalService
{
    public function __construct(
        private TableLifecycleService $tables,
        private PublicQrResolver $resolver,
        private SessionStatusRules $rules
    ) {}

    public function approve(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor
    ): CustomerSession {
        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor
        ) {
            [$table, $session] = $this->lockContext(
                $hotel, $outlet, $session
            );

            if (
                $session->status !== 'pending' ||
                $session->isPendingExpired()
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Session request is no longer valid.',
                ]);
            }

            if (! $table->isAvailable()) {
                throw ValidationException::withMessages([
                    'table' => 'Table is no longer available.',
                ]);
            }

            if ($session->guest_count > $table->capacity) {
                throw ValidationException::withMessages([
                    'guest_count' => 'Guest count exceeds table capacity.',
                ]);
            }

            $qr = TableQrCode::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_table_id', $table->id)
                ->where('id', $session->table_qr_code_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! $qr->isActive() ||
                $qr->version !== $session->qr_version
            ) {
                throw ValidationException::withMessages([
                    'session' => 'Customer must scan the current QR code.',
                ]);
            }

            $resolved = $this->resolver->resolve($qr->token);

            if (! $resolved['service_available']) {
                throw ValidationException::withMessages([
                    'outlet' => 'Restaurant service is unavailable.',
                ]);
            }

            $existing = CustomerSession::query()
                ->where('outlet_table_id', $table->id)
                ->live()
                ->exists();

            if ($existing) {
                throw ValidationException::withMessages([
                    'table' => 'Table already has an active visit.',
                ]);
            }

            if (! $session->participants()
                ->where('participant_type', 'host')
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->exists()) {
                throw ValidationException::withMessages([
                    'session' => 'Customer credential is no longer valid.',
                ]);
            }

            $session->forceFill([
                'status' => 'active',
                'opened_by' => $actor->id,
                'started_at' => now(),
                'last_activity_at' => now(),
            ])->save();

            $table->service_status = 'occupied';
            $table->save();

            $this->tables->recordHistory(
                $table,
                $actor,
                'available',
                'occupied',
                'service',
                'Customer session approved'
            );

            $session->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'session_approved',
                'previous_status' => 'pending',
                'new_status' => 'active',
            ]);

            return $session->fresh();
        });
    }

    public function reject(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session,
        User $actor,
        string $reason
    ): CustomerSession {
        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A valid rejection reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $session, $actor, $reason
        ) {
            [$table, $session] = $this->lockContext(
                $hotel, $outlet, $session
            );

            if ($session->status !== 'pending') {
                throw ValidationException::withMessages([
                    'session' => 'Only pending requests can be rejected.',
                ]);
            }

            $this->rules->ensureTransition(
                'pending', 'cancelled'
            );

            $session->forceFill([
                'status' => 'cancelled',
                'closed_by' => $actor->id,
                'closed_at' => now(),
                'closure_reason' => $reason,
            ])->save();

            $session->participants()->update([
                'status' => 'revoked',
                'revoked_at' => now(),
            ]);

            $session->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'session_rejected',
                'previous_status' => 'pending',
                'new_status' => 'cancelled',
                'reason' => $reason,
            ]);

            event(new CustomerSessionClosed($session->id));

            return $session->fresh();
        });
    }

    public function lockContext(
        Hotel $hotel,
        Outlet $outlet,
        CustomerSession $session
    ): array {
        $table = OutletTable::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->findOrFail($session->outlet_table_id);

        $table = $this->tables->lockTable(
            $hotel, $outlet, $table
        );

        $session = CustomerSession::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->where('outlet_table_id', $table->id)
            ->lockForUpdate()
            ->findOrFail($session->id);

        return [$table, $session];
    }
}
