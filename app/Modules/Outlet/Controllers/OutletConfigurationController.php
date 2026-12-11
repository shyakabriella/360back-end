<?php

namespace App\Modules\Outlet\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\OutletServiceArea;
use App\Models\User;
use App\Modules\Outlet\Services\OutletFacilitiesService;
use App\Modules\Outlet\Services\OutletMembershipService;
use App\Modules\Outlet\Services\OutletScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OutletConfigurationController extends Controller
{
    public function areas(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.areas.view', $hotel, $outlet);

        return response()->json([
            'data' => $outlet->serviceAreas()
                ->orderBy('sort_order')
                ->paginate(20),
        ]);
    }

    public function storeArea(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletFacilitiesService $service
    ) {
        $this->authorizeOutlet('outlets.areas.create', $hotel, $outlet);

        return response()->json([
            'data' => $service->saveArea(
                $hotel,
                $outlet,
                $request->all()
            ),
        ], 201);
    }

    public function updateArea(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletServiceArea $area,
        OutletFacilitiesService $service
    ) {
        $this->authorizeOutlet('outlets.areas.update', $hotel, $outlet);

        abort_unless(
            (int) $area->outlet_id === (int) $outlet->id,
            404
        );

        return response()->json([
            'data' => $service->saveArea(
                $hotel,
                $outlet,
                $request->all(),
                $area
            ),
        ]);
    }

    public function stations(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.stations.view', $hotel, $outlet);

        return response()->json([
            'data' => $outlet->preparationStations()
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function storeStation(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletFacilitiesService $service
    ) {
        $this->authorizeOutlet('outlets.stations.create', $hotel, $outlet);

        return response()->json([
            'data' => $service->saveStation(
                $hotel,
                $outlet,
                $request->all()
            ),
        ], 201);
    }

    public function updateStation(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        OutletFacilitiesService $service
    ) {
        $this->authorizeOutlet('outlets.stations.update', $hotel, $outlet);

        abort_unless(
            (int) $station->outlet_id === (int) $outlet->id,
            404
        );

        return response()->json([
            'data' => $service->saveStation(
                $hotel,
                $outlet,
                $request->all(),
                $station
            ),
        ]);
    }

    public function hours(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.hours.view', $hotel, $outlet);

        return response()->json([
            'data' => $outlet->operatingHours()
                ->orderBy('day_of_week')
                ->get(),
        ]);
    }

    public function updateHours(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletScheduleService $service
    ) {
        $this->authorizeOutlet('outlets.hours.update', $hotel, $outlet);

        $data = $request->validate([
            'schedule' => ['required', 'array', 'size:7'],
        ]);

        return response()->json([
            'data' => $service->replace(
                $hotel,
                $outlet,
                $data['schedule']
            ),
        ]);
    }

    public function members(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.members.view', $hotel, $outlet);

        return response()->json([
            'data' => $outlet->memberships()
                ->with('user:id,name,email')
                ->where('status', 'active')
                ->paginate(20),
        ]);
    }

    public function assignMember(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletMembershipService $service
    ) {
        $this->authorizeOutlet('outlets.members.assign', $hotel, $outlet);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'assignment_type' => [
                'required',
                Rule::in(config('outlets.assignment_types')),
            ],
        ]);

        $employee = User::findOrFail($data['user_id']);

        return response()->json([
            'data' => $service->assign(
                $hotel,
                $outlet,
                $employee,
                $request->user(),
                $data['assignment_type']
            ),
        ]);
    }

    public function removeMember(
        Hotel $hotel,
        Outlet $outlet,
        User $user,
        OutletMembershipService $service
    ) {
        $this->authorizeOutlet('outlets.members.remove', $hotel, $outlet);

        $service->remove($hotel, $outlet, $user);

        return response()->json([
            'success' => true,
            'message' => 'Outlet employee assignment removed.',
        ]);
    }

    private function authorizeOutlet(
        string $permission,
        Hotel $hotel,
        Outlet $outlet
    ): void {
        Gate::authorize($permission, $hotel);

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );
    }
}
