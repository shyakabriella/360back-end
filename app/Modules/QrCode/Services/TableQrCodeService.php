<?php

namespace App\Modules\QrCode\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;
use App\Models\User;
use App\Modules\Table\Services\TableLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TableQrCodeService
{
    public function __construct(
        private QrTokenService $tokens,
        private TableLifecycleService $tables
    ) {}

    public function generate(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor
    ): TableQrCode {
        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor
        ) {
            $table = $this->tables->lockTable(
                $hotel, $outlet, $table
            );

            $this->ensureTableEnabled($table);

            $existing = TableQrCode::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_table_id', $table->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! $existing->isActive()) {
                    throw ValidationException::withMessages([
                        'qr_code' => 'Regenerate the revoked QR code.',
                    ]);
                }

                return $existing;
            }

            $token = $this->tokens->generate();

            $qr = new TableQrCode;

            $qr->forceFill([
                'public_id' => (string) Str::ulid(),
                'hotel_id' => $hotel->id,
                'outlet_table_id' => $table->id,
                'token' => $token,
                'token_hash' => $this->tokens->hash($token),
                'version' => 1,
                'status' => 'active',
                'generated_by' => $actor->id,
                'generated_at' => now(),
                'revoked_at' => null,
            ])->save();

            $this->record(
                $qr, $actor, 'generated'
            );

            return $qr->fresh();
        });
    }

    public function regenerate(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor,
        string $reason
    ): TableQrCode {
        $this->validateReason($reason);

        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor, $reason
        ) {
            $table = $this->tables->lockTable(
                $hotel, $outlet, $table
            );

            $this->ensureTableEnabled($table);

            $qr = $this->findQr($hotel, $table);

            $token = $this->tokens->generate();

            $qr->forceFill([
                'token' => $token,
                'token_hash' => $this->tokens->hash($token),
                'version' => $qr->version + 1,
                'status' => 'active',
                'generated_by' => $actor->id,
                'generated_at' => now(),
                'revoked_at' => null,
            ])->save();

            $this->record(
                $qr, $actor, 'regenerated', $reason
            );

            return $qr->fresh();
        });
    }

    public function revoke(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor,
        string $reason
    ): TableQrCode {
        $this->validateReason($reason);

        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor, $reason
        ) {
            $table = $this->tables->lockTable(
                $hotel, $outlet, $table
            );

            $qr = $this->findQr($hotel, $table);

            if (! $qr->isActive()) {
                return $qr;
            }

            $qr->forceFill([
                'status' => 'revoked',
                'revoked_at' => now(),
            ])->save();

            $this->record(
                $qr, $actor, 'revoked', $reason
            );

            return $qr->fresh();
        });
    }

    private function findQr(
        Hotel $hotel,
        OutletTable $table
    ): TableQrCode {
        return TableQrCode::query()
            ->where('hotel_id', $hotel->id)
            ->where('outlet_table_id', $table->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function ensureTableEnabled(
        OutletTable $table
    ): void {
        if (
            ! $table->isActive() ||
            ! $table->qr_ordering_enabled ||
            ! $table->outlet()
                ->active()
                ->where('qr_ordering_enabled', true)
                ->where('dine_in_enabled', true)
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'table' => 'Table is not enabled for QR operations.',
            ]);
        }
    }

    private function validateReason(string $reason): void
    {
        if (blank($reason) || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A valid reason is required.',
            ]);
        }
    }

    private function record(
        TableQrCode $qr,
        User $actor,
        string $action,
        ?string $reason = null
    ): void {
        $qr->histories()->create([
            'performed_by' => $actor->id,
            'action' => $action,
            'version' => $qr->version,
            'reason' => $reason,
        ]);
    }
}
