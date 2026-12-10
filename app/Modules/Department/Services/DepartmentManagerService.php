<?php

namespace App\Modules\Department\Services;

use App\Models\Department;
use App\Models\DepartmentManager;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepartmentManagerService
{
    public function __construct(
        private HotelMembershipVerifier $membershipVerifier
    ) {}

    public function assign(
        Hotel $hotel,
        Department $department,
        User $employee,
        User $actor
    ): DepartmentManager {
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

            $isMember = $department->memberships()
                ->where('user_id', $employee->id)
                ->where('status', 'active')
                ->exists();

            if (
                ! $isMember ||
                ! $employee->fresh()?->isActive() ||
                ! $this->membershipVerifier->isActiveMember(
                    $hotel,
                    $employee
                )
            ) {
                throw ValidationException::withMessages([
                    'user_id' => 'Manager must be an active department and hotel member.',
                ]);
            }

            $manager = $department->managers()
                ->where('user_id', $employee->id)
                ->first();

            if ($manager?->status === 'active') {
                return $manager;
            }

            return $department->managers()->updateOrCreate(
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

            $manager = $department->managers()
                ->where('user_id', $employee->id)
                ->firstOrFail();

            $manager->update([
                'status' => 'inactive',
                'ended_at' => now(),
            ]);
        });
    }
}
