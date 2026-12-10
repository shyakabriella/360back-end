<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use App\Models\WaiterTableAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WaiterAssignmentReleaseService
{
    public function __construct(
        private WaiterProfileService $profiles
    ) {}

    public function release(
        Hotel $hotel,
        Outlet $outlet,
        WaiterTableAssignment $assignment,
        User $actor,
        string $reason
    ): WaiterTableAssignment {
        $reason = trim($reason);

        if (
            blank($reason) ||
            mb_strlen($reason) > 1000
        ) {
            throw ValidationException::withMessages([
                'reason' => 'A valid release reason is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet,
            $assignment, $actor, $reason
        ) {
            $outlet = $this->profiles->lockOutlet(
                $hotel, $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.tables.release',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $assignment = WaiterTableAssignment::query()
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            if (! $assignment->isActive()) {
                return $assignment;
            }

            $table = OutletTable::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($assignment->outlet_table_id);

            if ($table->service_status === 'occupied') {
                throw ValidationException::withMessages([
                    'table' => 'Occupied tables require controlled handover.',
                ]);
            }

            if (
                $assignment->isPrimary() &&
                WaiterTableAssignment::query()
                    ->where('outlet_table_id', $table->id)
                    ->active()
                    ->backup()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'assignment' => 'Release or transfer the backup assignment first.',
                ]);
            }

            $assignment->forceFill([
                'status' => 'ended',

                'ended_by' => $actor->id,

                'ended_at' => now(),

                'end_reason' => $reason,
            ])->save();

            return $assignment->fresh();
        });
    }
}
