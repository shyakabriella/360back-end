<?php

namespace App\Modules\Department\Services;

use App\Models\Department;
use App\Models\DepartmentMembership;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepartmentMembershipService
{
    public function __construct(
        private HotelMembershipVerifier $membershipVerifier
    ) {}

    public function assign(
        Hotel $hotel,
        Department $department,
        User $employee,
        User $actor
    ): DepartmentMembership {
        return DB::transaction(function () use (
            $hotel, $department, $employee, $actor
        ) {
            Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $department = Department::query()
                ->forHotel($hotel->id)
                ->active()
                ->lockForUpdate()
                ->findOrFail($department->id);

            if (
                ! $employee->fresh()?->isActive() ||
                ! $this->membershipVerifier->isActiveMember(
                    $hotel,
                    $employee
                )
            ) {
                throw ValidationException::withMessages([
                    'user_id' => 'Employee must have an active membership in this hotel.',
                ]);
            }

            $membership = $department->memberships()
                ->where('user_id', $employee->id)
                ->first();

            if ($membership?->status === 'active') {
                return $membership;
            }

            return $department->memberships()->updateOrCreate(
                ['user_id' => $employee->id],
                [
                    'status' => 'active',
                    'assigned_by' => $actor->id,
                    'assigned_at' => now(),
                    'ended_at' => null,
                ]
            );
        });
    }

    public function remove(
        Hotel $hotel,
        Department $department,
        User $employee
    ): void {
        DB::transaction(function () use (
            $hotel, $department, $employee
        ) {
            Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $department = Department::query()
                ->forHotel($hotel->id)
                ->lockForUpdate()
                ->findOrFail($department->id);

            $membership = $department->memberships()
                ->where('user_id', $employee->id)
                ->firstOrFail();

            $department->managers()
                ->where('user_id', $employee->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'inactive',
                    'ended_at' => now(),
                ]);

            $membership->update([
                'status' => 'inactive',
                'ended_at' => now(),
            ]);
        });
    }
}
