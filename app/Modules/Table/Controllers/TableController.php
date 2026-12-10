<?php

namespace App\Modules\Table\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletTable;
use App\Modules\Table\Resources\TableResource;
use App\Modules\Table\Services\BulkTableService;
use App\Modules\Table\Services\TableLayoutService;
use App\Modules\Table\Services\TableLifecycleService;
use App\Modules\Table\Services\TableService;
use App\Modules\Table\Services\TableStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TableController extends Controller
{
    public function index(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeScope('tables.view', $hotel, $outlet);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'service_status' => [
                'nullable',
                Rule::in(array_keys(config('outlet_tables.service_statuses'))),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tables = OutletTable::query()
            ->forHotel($hotel->id)
            ->forOutlet($outlet->id)
            ->with('serviceArea')
            ->when(
                $data['search'] ?? null,
                function ($query, $search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%");
                    });
                }
            )
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->when(
                $data['service_status'] ?? null,
                fn ($query, $status) => $query->where('service_status', $status)
            )
            ->orderBy('sort_order')
            ->orderBy('code')
            ->paginate($data['per_page'] ?? 20);

        return TableResource::collection($tables);
    }

    public function store(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        TableService $service
    ) {
        $this->authorizeScope('tables.create', $hotel, $outlet);

        return (new TableResource(
            $service->create($hotel, $outlet, $request->all())
        ))->response()->setStatusCode(201);
    }

    public function bulkStore(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        BulkTableService $service
    ) {
        $this->authorizeScope('tables.bulk-create', $hotel, $outlet);

        return TableResource::collection(
            $service->create($hotel, $outlet, $request->all())
        )->response()->setStatusCode(201);
    }

    public function show(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table
    ) {
        $this->authorizeScope('tables.view', $hotel, $outlet, $table);

        return new TableResource(
            $table->load('serviceArea')
        );
    }

    public function update(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableLifecycleService $service
    ) {
        $this->authorizeScope('tables.update', $hotel, $outlet, $table);

        return new TableResource(
            $service->update(
                $hotel, $outlet, $table, $request->all()
            )
        );
    }

    public function activate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableLifecycleService $service
    ) {
        $this->authorizeScope('tables.activate', $hotel, $outlet, $table);

        return new TableResource(
            $service->activate(
                $hotel, $outlet, $table, $request->user()
            )
        );
    }

    public function deactivate(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableLifecycleService $service
    ) {
        $this->authorizeScope('tables.deactivate', $hotel, $outlet, $table);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return new TableResource(
            $service->deactivate(
                $hotel,
                $outlet,
                $table,
                $request->user(),
                $data['reason'] ?? null
            )
        );
    }

    public function changeStatus(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table,
        TableStatusService $service
    ) {
        $this->authorizeScope(
            'tables.status.update', $hotel, $outlet, $table
        );

        $data = $request->validate([
            'service_status' => [
                'required',
                Rule::in(array_keys(config('outlet_tables.service_statuses'))),
            ],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        return new TableResource(
            $service->change(
                $hotel,
                $outlet,
                $table,
                $request->user(),
                $data['service_status'],
                $data['reason'] ?? null
            )
        );
    }

    public function history(
        Hotel $hotel,
        Outlet $outlet,
        OutletTable $table
    ) {
        $this->authorizeScope(
            'tables.history.view', $hotel, $outlet, $table
        );

        return response()->json([
            'data' => $table->statusHistories()
                ->with('changedBy:id,name')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function updateLayout(
        Request $request,
        Hotel $hotel,
        Outlet $outlet,
        TableLayoutService $service
    ) {
        $this->authorizeScope(
            'tables.layout.update', $hotel, $outlet
        );

        $data = $request->validate([
            'positions' => ['required', 'array', 'min:1', 'max:100'],
        ]);

        return TableResource::collection(
            $service->update(
                $hotel, $outlet, $data['positions']
            )
        );
    }

    private function authorizeScope(
        string $permission,
        Hotel $hotel,
        Outlet $outlet,
        ?OutletTable $table = null
    ): void {
        Gate::authorize($permission, $hotel);

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id,
            404
        );

        if ($table) {
            abort_unless(
                (int) $table->hotel_id === (int) $hotel->id &&
                (int) $table->outlet_id === (int) $outlet->id,
                404
            );
        }
    }
}
