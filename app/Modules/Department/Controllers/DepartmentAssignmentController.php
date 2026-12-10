<?php

namespace App\Modules\Department\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\Department\Requests\AssignDepartmentManagerRequest;
use App\Modules\Department\Requests\AssignDepartmentMemberRequest;
use App\Modules\Department\Resources\DepartmentMemberResource;
use App\Modules\Department\Services\DepartmentManagerService;
use App\Modules\Department\Services\DepartmentMembershipService;
use Illuminate\Support\Facades\Gate;

class DepartmentAssignmentController extends Controller
{
    public function members(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.members.view', $hotel);

        return DepartmentMemberResource::collection(
            $department->memberships()
                ->with('user')
                ->where('status', 'active')
                ->paginate(20)
        );
    }

    public function assignMember(
        AssignDepartmentMemberRequest $request,
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        $employee = User::findOrFail(
            $request->validated()['user_id']
        );

        $membership = app(DepartmentMembershipService::class)
            ->assign(
                $hotel,
                $department,
                $employee,
                $request->user()
            );

        return new DepartmentMemberResource(
            $membership->load('user')
        );
    }

    public function removeMember(
        Hotel $hotel,
        Department $department,
        User $user
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.members.remove', $hotel);

        app(DepartmentMembershipService::class)
            ->remove($hotel, $department, $user);

        return response()->json([
            'success' => true,
            'message' => 'Employee removed from department.',
        ]);
    }

    public function managers(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.managers.view', $hotel);

        return DepartmentMemberResource::collection(
            $department->managers()
                ->with('user')
                ->where('status', 'active')
                ->paginate(20)
        );
    }

    public function assignManager(
        AssignDepartmentManagerRequest $request,
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        $employee = User::findOrFail(
            $request->validated()['user_id']
        );

        $manager = app(DepartmentManagerService::class)
            ->assign(
                $hotel,
                $department,
                $employee,
                $request->user()
            );

        return new DepartmentMemberResource(
            $manager->load('user')
        );
    }

    public function removeManager(
        Hotel $hotel,
        Department $department,
        User $user
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.managers.remove', $hotel);

        app(DepartmentManagerService::class)
            ->remove($hotel, $department, $user);

        return response()->json([
            'success' => true,
            'message' => 'Department manager assignment removed.',
        ]);
    }

    private function ensureHotel(
        Hotel $hotel,
        Department $department
    ): void {
        abort_unless(
            (int) $department->hotel_id === (int) $hotel->id,
            404
        );
    }
}
