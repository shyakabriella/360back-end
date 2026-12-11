<?php

namespace App\Modules\Outlet\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletMembership;
use App\Models\User;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OutletMembershipService
{
    public function __construct(
        private HotelMembershipVerifier $membershipVerifier,
        private OutletLifecycleService $lifecycle
    ) {}

    public function assign(
        Hotel $hotel,
        Outlet $outlet,
        User $employee,
        User $actor,
        string $assignmentType
    ): OutletMembership {
        Validator::make([
            'assignment_type' => $assignmentType,
        ], [
            'assignment_type' => [
                'required',
                Rule::in(config('outlets.assignment_types')),
            ],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $employee, $actor, $assignmentType
        ) {
            $outlet = $this->lifecycle->lockOutlet(
                $hotel,
                $outlet
            );

            if (! $outlet->isActive()) {
                throw ValidationException::withMessages([
                    'outlet' => 'Outlet must be active.',
                ]);
            }

            if (
                ! $employee->fresh()?->isActive() ||
                ! $this->membershipVerifier->isActiveMember(
                    $hotel,
                    $employee
                )
            ) {
                throw ValidationException::withMessages([
                    'user_id' => 'Employee must belong to this hotel.',
                ]);
            }

            $membership = $outlet->memberships()
                ->where('user_id', $employee->id)
                ->first();

            if (
                $membership?->status === 'active' &&
                $membership->assignment_type === $assignmentType
            ) {
                return $membership;
            }

            return $outlet->memberships()->updateOrCreate(
                ['user_id' => $employee->id],
                [
                    'assignment_type' => $assignmentType,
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
        Outlet $outlet,
        User $employee
    ): void {
        DB::transaction(function () use (
            $hotel, $outlet, $employee
        ) {
            $outlet = $this->lifecycle->lockOutlet(
                $hotel,
                $outlet
            );

            $membership = $outlet->memberships()
                ->where('user_id', $employee->id)
                ->firstOrFail();

            if ($membership->status === 'active') {
                $membership->update([
                    'status' => 'inactive',
                    'ended_at' => now(),
                ]);
            }
        });
    }
}
