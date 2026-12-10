<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WaiterProfileService
{
    public function __construct(
        private WaiterEligibilityVerifier $eligibility
    ) {}

    public function lockOutlet(
        Hotel $hotel,
        Outlet $outlet
    ): Outlet {
        Hotel::query()
            ->lockForUpdate()
            ->findOrFail($hotel->id);

        return Outlet::query()
            ->where('hotel_id', $hotel->id)
            ->lockForUpdate()
            ->findOrFail($outlet->id);
    }

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        User $waiter,
        User $actor,
        array $data
    ): WaiterProfile {
        $data = Validator::make($data, [
            'maximum_tables' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],

            'automatic_assignment_enabled' => [
                'sometimes',
                'boolean',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $waiter,
            $actor, $data
        ) {
            $outlet = $this->lockOutlet(
                $hotel,
                $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.profiles.create',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            abort_unless(
                $outlet->isActive(),
                422,
                'Outlet must be active.'
            );

            $waiter = User::query()
                ->findOrFail($waiter->id);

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
                WaiterProfile::query()
                    ->forOutlet($outlet->id)
                    ->where('user_id', $waiter->id)
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'user' => 'Waiter already has a profile in this outlet.',
                ]);
            }

            $profile = new WaiterProfile;

            $profile->forceFill([
                'hotel_id' => $hotel->id,
                'outlet_id' => $outlet->id,
                'user_id' => $waiter->id,

                'status' => 'active',

                'availability_status' => 'off_duty',

                'maximum_tables' => $data['maximum_tables'] ??
                    config(
                        'waiter_assignment.default_maximum_tables',
                        5
                    ),

                'automatic_assignment_enabled' => $data['automatic_assignment_enabled'] ?? true,

                'availability_changed_at' => now(),

                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }

    public function lockProfile(
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile
    ): WaiterProfile {
        return WaiterProfile::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->lockForUpdate()
            ->findOrFail($profile->id);
    }

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        User $actor,
        array $data
    ): WaiterProfile {
        $data = Validator::make($data, [
            'maximum_tables' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],

            'automatic_assignment_enabled' => [
                'sometimes',
                'boolean',
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $actor, $data
        ) {
            $outlet = $this->lockOutlet(
                $hotel, $outlet
            );

            Gate::forUser($actor)->authorize(
                'waiter-assignment.profiles.update',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $profile = $this->lockProfile(
                $hotel, $outlet, $profile
            );

            if (isset($data['maximum_tables'])) {
                $activeCount = $profile
                    ->tableAssignments()
                    ->active()
                    ->count();

                if (
                    $data['maximum_tables'] < $activeCount
                ) {
                    throw ValidationException::withMessages([
                        'maximum_tables' => 'Capacity cannot be below current assignments.',
                    ]);
                }
            }

            $profile->forceFill([
                ...$data,
                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }
}
