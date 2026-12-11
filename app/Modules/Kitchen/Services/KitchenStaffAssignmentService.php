<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStaffAssignment;
use App\Models\KitchenStationProfile;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenStaffEligibilityVerifier;
use App\Modules\Kitchen\Contracts\KitchenWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class KitchenStaffAssignmentService
{
    public function __construct(
        private KitchenProfileService $profiles,
        private KitchenOperationalRules $rules,
        private KitchenStaffEligibilityVerifier $eligibility
    ) {}

    public function assign(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        User $employee,
        User $actor,
        string $role,
        ?string $reason = null
    ): KitchenStaffAssignment {
        Validator::make([
            'reason' => $reason,
        ], [
            'reason' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ])->validate();

        if (! $this->rules->validStaffRole($role)) {
            throw ValidationException::withMessages([
                'role' => 'Invalid kitchen staff role.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $employee, $actor, $role, $reason
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            Gate::forUser($actor)->authorize(
                'kitchen.staff.assign',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $station = $profile
                ->preparationStation()
                ->firstOrFail();

            $employee = User::query()
                ->findOrFail($employee->id);

            abort_unless(
                $profile->isActive() &&
                $station->status === 'active' &&
                $outlet->fresh()?->isActive() &&
                $employee->isActive() &&
                $this->eligibility->isEligible(
                    $hotel,
                    $outlet,
                    $station,
                    $employee,
                    $role
                ),
                403
            );

            $existing = $profile->staffAssignments()
                ->where('user_id', $employee->id)
                ->active()
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->assignment_role === $role) {
                    return $existing;
                }

                throw ValidationException::withMessages([
                    'employee' => 'End the existing assignment before changing roles.',
                ]);
            }

            $assignment = new KitchenStaffAssignment;

            $assignment->forceFill([
                'kitchen_station_profile_id' => $profile->id,

                'user_id' => $employee->id,

                'assignment_role' => $role,

                'status' => 'active',

                'assigned_by' => $actor->id,

                'assigned_at' => now(),

                'assignment_reason' => $reason,
            ])->save();

            return $assignment->fresh();
        });
    }

    public function release(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        KitchenStaffAssignment $assignment,
        User $actor,
        string $reason
    ): KitchenStaffAssignment {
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
            $hotel, $outlet, $profile,
            $assignment, $actor, $reason
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            Gate::forUser($actor)->authorize(
                'kitchen.staff.release',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            $assignment = $profile
                ->staffAssignments()
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            if (! $assignment->isActive()) {
                return $assignment;
            }

            $contract = KitchenWorkloadVerifier::class;

            if (
                ! app()->bound($contract) ||
                ! app($contract)->canReleaseStaff(
                    $assignment
                )
            ) {
                throw ValidationException::withMessages([
                    'assignment' => 'Unresolved kitchen responsibilities require verification.',
                ]);
            }

            $assignment->forceFill([
                'status' => 'ended',

                'ended_at' => now(),

                'ended_by' => $actor->id,

                'end_reason' => $reason,
            ])->save();

            return $assignment->fresh();
        });
    }
}
