<?php

namespace App\Modules\WaiterAssignment\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\WaiterProfile;
use App\Modules\WaiterAssignment\Resources\WaiterProfileResource;
use App\Modules\WaiterAssignment\Services\WaiterAvailabilityService;
use App\Modules\WaiterAssignment\Services\WaiterProfileLifecycleService;
use App\Modules\WaiterAssignment\Services\WaiterProfileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WaiterProfileController extends Controller
{
    public function index(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeScope(
            'waiter-assignment.profiles.view',
            $hotel,
            $outlet
        );

        $data = $request->validate([
            'availability_status' => [
                'nullable',
                Rule::in(
                    config('waiter_assignment.availability_statuses')
                ),
            ],
        ]);

        $profiles = WaiterProfile::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->with('user')
            ->withCount([
                'tableAssignments' => fn ($query) => $query->active(),
                'sessionAssignments' => fn ($query) => $query->active(),
            ])
            ->when(
                $data['availability_status'] ?? null,
                fn ($query, $status) => $query->where('availability_status', $status)
            )
            ->orderBy('id')
            ->paginate(30);

        return WaiterProfileResource::collection($profiles);
    }

    public function show(
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile
    ) {
        $this->authorizeScope(
            'waiter-assignment.profiles.view',
            $hotel,
            $outlet,
            $profile
        );

        return new WaiterProfileResource(
            $profile->load('user')
        );
    }

    public function update(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        WaiterProfileService $service
    ) {
        $this->authorizeScope(
            'waiter-assignment.profiles.update',
            $hotel,
            $outlet,
            $profile
        );

        return new WaiterProfileResource(
            $service->update(
                $hotel,
                $outlet,
                $profile,
                $request->user(),
                $request->all()
            )
        );
    }

    public function availability(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        WaiterAvailabilityService $service
    ) {
        $this->authorizeScope(
            'waiter-assignment.availability.update',
            $hotel,
            $outlet,
            $profile
        );

        $data = $request->validate([
            'availability_status' => [
                'required',
                Rule::in(
                    config('waiter_assignment.availability_statuses')
                ),
            ],
        ]);

        return new WaiterProfileResource(
            $service->change(
                $hotel,
                $outlet,
                $profile,
                $request->user(),
                $data['availability_status']
            )
        );
    }

    public function status(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        WaiterProfile $profile,
        WaiterProfileLifecycleService $service
    ) {
        $data = $request->validate([
            'status' => [
                'required',
                'in:active,inactive',
            ],
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ]);

        $permission = $data['status'] === 'active'
            ? 'waiter-assignment.profiles.activate'
            : 'waiter-assignment.profiles.deactivate';

        $this->authorizeScope(
            $permission,
            $hotel,
            $outlet,
            $profile
        );

        return new WaiterProfileResource(
            $service->change(
                $hotel,
                $outlet,
                $profile,
                $request->user(),
                $data['status'],
                $data['reason']
            )
        );
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        ?WaiterProfile $profile = null
    ): void {
        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        if ($profile) {
            abort_unless(
                (int) $profile->hotel_id === (int) $hotel->id &&
                (int) $profile->outlet_id === (int) $outlet->id,
                404
            );
        }

        Gate::authorize(
            $permission,
            [$hotel, $outlet]
        );
    }
}
