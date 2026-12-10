<?php

namespace App\Modules\Table\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TableStatusService
{
    public function __construct(
        private TableLifecycleService $lifecycle,
        private TableStatusRules $rules
    ) {}

    public function change(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor,
        string $status,
        ?string $reason = null
    ): OutletTable {
        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor, $status, $reason
        ) {
            $table = $this->lifecycle->lockTable(
                $hotel, $outlet, $table
            );

            if (! $table->isActive()) {
                throw ValidationException::withMessages([
                    'table' => 'Table must be active.',
                ]);
            }

            $previous = $table->service_status;

            $this->rules->ensureTransition($previous, $status);

            if ($previous === $status) {
                return $table;
            }

            if ($previous === 'occupied' || $status === 'occupied') {
                throw ValidationException::withMessages([
                    'service_status' => 'Occupancy must be managed through customer sessions.',
                ]);
            }

            if ($status === 'out_of_service' && blank($reason)) {
                throw ValidationException::withMessages([
                    'reason' => 'A reason is required.',
                ]);
            }

            $table->service_status = $status;
            $table->save();

            $this->lifecycle->recordHistory(
                $table,
                $actor,
                $previous,
                $status,
                'service',
                $reason
            );

            return $table->fresh();
        });
    }
}
