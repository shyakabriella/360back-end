<?php

namespace App\Modules\Outlet\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\OutletServiceArea;
use App\Models\User;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\Outlet\Services\OutletArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class OutletWorkspaceController extends Controller
{
    public function options(Request $request, Hotel $hotel)
    {
        Gate::authorize('outlets.view', $hotel);

        $permissions = [];

        foreach (array_keys(config('outlet_permissions')) as $permission) {
            $permissions[$permission] = Gate::allows($permission, $hotel);
        }

        $departments = collect();

        if (
            $permissions['outlets.create'] ||
            $permissions['outlets.update'] ||
            $permissions['outlets.stations.create'] ||
            $permissions['outlets.stations.update']
        ) {
            $departments = Department::query()
                ->forHotel($hotel->id)
                ->active()
                ->orderBy('name')
                ->limit(500)
                ->get(['public_id', 'name', 'code']);
        }

        return response()->json([
            'data' => [
                'hotel' => [
                    'public_id' => $hotel->public_id,
                    'name' => $hotel->name,
                ],
                'permissions' => $permissions,
                'types' => config('outlets.types'),
                'area_types' => config('outlets.area_types'),
                'station_types' => config('outlets.station_types'),
                'assignment_types' => config('outlets.assignment_types'),
                'days' => config('outlets.days'),
                'departments' => $departments,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function employees(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access,
        HotelMembershipVerifier $verifier
    ) {
        $access->authorize('outlets.members.assign', $hotel, $outlet);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ]);

        $query = User::query()
            ->where('status', 'active')
            ->whereIn(
                'id',
                DB::table('hotel_memberships')
                    ->where('hotel_id', $hotel->id)
                    ->where('status', 'active')
                    ->select('user_id')
            )
            ->whereIn(
                'id',
                DB::table('organization_memberships')
                    ->where('organization_id', $hotel->organization_id)
                    ->where('status', 'active')
                    ->select('user_id')
            );

        if (! empty($filters['search'])) {
            $search = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $filters['search']
            );

            $query->whereRaw(
                "name LIKE ? ESCAPE '!'",
                ["%{$search}%"]
            );
        }

        $employees = $query
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20, ['id', 'name', 'email', 'status']);

        $assignments = $outlet->memberships()
            ->where('status', 'active')
            ->whereIn('user_id', $employees->getCollection()->pluck('id'))
            ->pluck('assignment_type', 'user_id');

        $rows = $employees->getCollection()
            ->filter(fn (User $employee) => $verifier->isActiveMember($hotel, $employee)
            )
            ->map(fn (User $employee) => [
                'user_id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'assignment_type' => $assignments->get($employee->id),
            ])
            ->values();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'total' => $employees->total(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function archiveOutlet(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletAccess $access,
        OutletArchiveService $archive
    ) {
        $access->authorize('outlets.archive', $hotel, $outlet);

        $archive->outlet($hotel, $outlet, $request->user());

        return response()->noContent();
    }

    public function archiveArea(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletServiceArea $area,
        OutletAccess $access,
        OutletArchiveService $archive
    ) {
        $access->authorize('outlets.areas.archive', $hotel, $outlet);

        abort_unless((int) $area->outlet_id === (int) $outlet->id, 404);

        $archive->area($hotel, $outlet, $area, $request->user());

        return response()->noContent();
    }

    public function archiveStation(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        OutletAccess $access,
        OutletArchiveService $archive
    ) {
        $access->authorize('outlets.stations.archive', $hotel, $outlet);

        abort_unless((int) $station->outlet_id === (int) $outlet->id, 404);

        $archive->station($hotel, $outlet, $station, $request->user());

        return response()->noContent();
    }
}
