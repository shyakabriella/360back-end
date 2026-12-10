<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterTableAssignment;
use App\Modules\Settings\Services\HotelSettingsService;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AutomaticWaiterTableService
{
    public function __construct(
        private WaiterProfileService $profiles,
        private WaiterWorkloadService $workload,
        private WaiterTableAssignmentService $assignments,
        private WaiterEligibilityVerifier $eligibility,
        private HotelSettingsService $settings,
        private WaiterAssignmentHistoryService $history
    ) {}

    public function allocate(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        User $actor
    ): WaiterTableAssignment {
        return DB::transaction(function () use (
            $hotel, $outlet, $table, $actor
        ) {
            $outlet = $this->profiles->lockOutlet(
                $hotel, $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.tables.auto-assign',
                [$hotel, $outlet]
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.tables.assign',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            if (! $this->settings->get(
                $hotel,
                'restaurant.automatic_waiter_assignment'
            )) {
                throw ValidationException::withMessages([
                    'assignment' => 'Automatic waiter assignment is disabled.',
                ]);
            }

            $table = OutletTable::query()
                ->where('hotel_id', $hotel->id)
                ->where('outlet_id', $outlet->id)
                ->lockForUpdate()
                ->findOrFail($table->id);

            if (
                ! $outlet->isActive() ||
                ! $table->isActive() ||
                $table->service_status === 'out_of_service'
            ) {
                throw ValidationException::withMessages([
                    'table' => 'Table or outlet is unavailable.',
                ]);
            }

            $existing = WaiterTableAssignment::query()
                ->where('outlet_table_id', $table->id)
                ->active()
                ->primary()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'table' => 'Table already has a primary waiter.',
                ]);
            }

            $candidates = WaiterProfile::query()
                ->forHotel($hotel->id)
                ->forOutlet($outlet->id)
                ->available()
                ->where(
                    'automatic_assignment_enabled',
                    true
                )
                ->with('user')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->filter(fn ($profile) => $profile->user?->isActive() &&
                    $this->eligibility->isEligible(
                        $hotel,
                        $outlet,
                        $profile->user
                    )
                );

            $counts = [];

            foreach ($candidates as $profile) {
                $counts[$profile->id] =
                    $profile->tableAssignments()
                        ->active()
                        ->count();
            }

            $selected = $this->workload->select(
                $candidates,
                $counts
            );

            if (! $selected) {
                throw ValidationException::withMessages([
                    'waiter' => 'No eligible waiter has available capacity.',
                ]);
            }

            $assignment = $this->assignments->assign(
                $hotel,
                $outlet,
                $table,
                $selected,
                $actor,
                'primary',
                'Automatic workload allocation'
            );

            $assignment->forceFill([
                'assignment_source' => 'automatic',
            ])->save();

            $this->history->record(
                $hotel,
                $outlet,
                $actor,
                'table_auto_assigned',
                'table_assignment',
                $assignment->public_id,
                [
                    'table_public_id' => $table->public_id,

                    'waiter_public_id' => $selected->public_id,
                ],
                'Automatic workload allocation'
            );

            return $assignment->fresh();
        });
    }
}
