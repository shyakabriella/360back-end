<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterTableAssignment;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WaiterTableAssignmentService
{
    public function __construct(
        private WaiterProfileService $profiles,
        private WaiterAvailabilityRules $rules,
        private WaiterEligibilityVerifier $eligibility
    ) {}

    public function assign(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        WaiterProfile $profile,
        User $actor,
        string $type = 'primary',
        ?string $reason = null
    ): WaiterTableAssignment {
        Validator::make([
            'assignment_type' => $type,
            'reason' => $reason,
        ], [
            'assignment_type' => [
                'required',
                'in:primary,backup',
            ],

            'reason' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $table,
            $profile, $actor, $type, $reason
        ) {
            $outlet = $this->profiles->lockOutlet(
                $hotel, $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.tables.assign',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $table = OutletTable::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($table->id);

            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            $waiter = $profile->user()->firstOrFail();

            abort_unless(
                $waiter->isActive() &&
                $this->eligibility->isEligible(
                    $hotel,
                    $outlet,
                    $waiter
                ),
                403
            );

            if (
                ! $outlet->isActive() ||
                ! $table->isActive() ||
                $table->service_status === 'out_of_service'
            ) {
                throw ValidationException::withMessages([
                    'table' => 'Table or outlet is unavailable.',
                ]);
            }

            if ($table->service_status === 'occupied') {
                throw ValidationException::withMessages([
                    'table' => 'Occupied tables require controlled visit handover.',
                ]);
            }

            if (
                $type === 'backup' &&
                ! config(
                    'waiter_assignment.allow_backup_waiters'
                )
            ) {
                throw ValidationException::withMessages([
                    'assignment_type' => 'Backup waiter assignments are disabled.',
                ]);
            }

            $existing = WaiterTableAssignment::query()
                ->where('outlet_table_id', $table->id)
                ->where('assignment_type', $type)
                ->active()
                ->first();

            if ($existing) {
                if (
                    (int) $existing->waiter_profile_id ===
                    (int) $profile->id
                ) {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'table' => 'This assignment position is already occupied.',
                ]);
            }

            if (
                WaiterTableAssignment::query()
                    ->where('outlet_table_id', $table->id)
                    ->where('waiter_profile_id', $profile->id)
                    ->active()
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'waiter' => 'Waiter is already assigned to this table.',
                ]);
            }

            if ($type === 'backup') {
                $hasPrimary = WaiterTableAssignment::query()
                    ->where('outlet_table_id', $table->id)
                    ->active()
                    ->primary()
                    ->exists();

                if (! $hasPrimary) {
                    throw ValidationException::withMessages([
                        'table' => 'Assign a primary waiter before adding a backup.',
                    ]);
                }
            }

            $count = $profile
                ->tableAssignments()
                ->active()
                ->count();

            if (
                ! $this->rules->canReceiveAssignment(
                    $profile, $count
                )
            ) {
                throw ValidationException::withMessages([
                    'waiter' => 'Waiter is unavailable or has reached capacity.',
                ]);
            }

            $assignment = new WaiterTableAssignment;

            $assignment->forceFill([
                'outlet_id' => $outlet->id,

                'outlet_table_id' => $table->id,

                'waiter_profile_id' => $profile->id,

                'assignment_type' => $type,

                'assignment_source' => 'manual',

                'status' => 'active',

                'assigned_by' => $actor->id,

                'assigned_at' => now(),

                'assignment_reason' => $reason,
            ])->save();

            $profile->forceFill([
                'last_assigned_at' => now(),
            ])->save();

            return $assignment->fresh();
        });
    }
}
