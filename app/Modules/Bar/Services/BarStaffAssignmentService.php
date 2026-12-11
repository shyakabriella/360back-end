<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BarStaffAssignmentService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarOperationalRules $rules,
        private BarStaffEligibilityVerifier $eligibility
    ) {}

    public function assign(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        User $employee,
        User $actor,
        string $role,
        ?string $reason = null
    ): BarStaffAssignment {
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
                'role' => 'Invalid bar staff role.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $employee, $actor, $role, $reason
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            $actor = $actor->fresh();

            abort_unless(
                $actor && $actor->isActive(),
                403
            );

            Gate::forUser($actor)->authorize(
                'bar.staff.assign',
                [$hotel, $outlet]
            );

            $station = $profile
                ->preparationStation()
                ->firstOrFail();

            $employee = User::query()
                ->findOrFail($employee->id);

            abort_unless(
                $profile->isActive() &&
                $station->status === 'active' &&
                array_key_exists($station->type, config('outlets.station_types', [])) &&
                    $this->rules->supportsStationType(
                        (string) $station->type
                    ) &&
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

            $assignment = new BarStaffAssignment;

            $assignment->forceFill([
                'bar_station_profile_id' => $profile->id,

                'user_id' => $employee->id,

                'assignment_role' => $role,

                'status' => 'active',

                'assigned_by' => $actor->id,

                'assigned_at' => now(),

                'assignment_reason' => $reason,
            ])->save();

            BarAudit::operation($profile, 'staff_assigned', $actor, $assignment->public_id, null,
                ['employee_id' => $employee->id, 'role' => $role], $reason);

            return $assignment->fresh();
        });
    }

    public function release(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarStaffAssignment $assignment,
        User $actor,
        string $reason
    ): BarStaffAssignment {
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

            $actor = $actor->fresh();

            abort_unless(
                $actor && $actor->isActive(),
                403
            );

            Gate::forUser($actor)->authorize(
                'bar.staff.release',
                [$hotel, $outlet]
            );

            $assignment = $profile
                ->staffAssignments()
                ->lockForUpdate()
                ->findOrFail($assignment->id);

            if (! $assignment->isActive()) {
                return $assignment;
            }

            $workload = app()->bound(BarWorkloadVerifier::class)
                ? app(BarWorkloadVerifier::class)
                : app(BarTicketWorkloadVerifier::class);

            if (! $workload->canReleaseStaff($assignment)) {
                throw ValidationException::withMessages([
                    'assignment' => 'Outstanding responsibilities or staff coverage require verification.',
                ]);
            }

            $assignment->forceFill([
                'status' => 'ended',

                'ended_at' => now(),

                'ended_by' => $actor->id,

                'end_reason' => $reason,
            ])->save();

            BarAudit::operation($profile, 'staff_released', $actor, $assignment->public_id,
                ['status' => 'active'], ['status' => 'ended'], $reason);

            return $assignment->fresh();
        });
    }
}
