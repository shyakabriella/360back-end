<?php

namespace App\Modules\Department\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\DepartmentTemplate;
use App\Models\Hotel;
use App\Modules\Department\Requests\InitializeDepartmentsRequest;
use App\Modules\Department\Requests\StoreDepartmentRequest;
use App\Modules\Department\Requests\UpdateDepartmentRequest;
use App\Modules\Department\Resources\DepartmentResource;
use App\Modules\Department\Resources\DepartmentTemplateResource;
use App\Modules\Department\Services\DepartmentLifecycleService;
use App\Modules\Department\Services\DepartmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DepartmentController extends Controller
{
    public function __construct(
        private DepartmentService $departments,
        private DepartmentLifecycleService $lifecycle
    ) {}

    public function templates()
    {
        Gate::authorize('department-templates.view');

        return DepartmentTemplateResource::collection(
            DepartmentTemplate::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get()
        );
    }

    public function index(Request $request, Hotel $hotel)
    {
        Gate::authorize('departments.view', $hotel);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $departments = Department::query()
            ->forHotel($hotel->id)
            ->with('parent')
            ->withCount([
                'memberships' => fn ($query) => $query->where('status', 'active'),

                'managers' => fn ($query) => $query->where('status', 'active'),
            ])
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
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($data['per_page'] ?? 20);

        return DepartmentResource::collection($departments);
    }

    public function store(
        StoreDepartmentRequest $request,
        Hotel $hotel
    ) {
        $department = $this->departments->create(
            $hotel,
            $request->validated()
        );

        return (new DepartmentResource($department))
            ->response()
            ->setStatusCode(201);
    }

    public function initialize(
        InitializeDepartmentsRequest $request,
        Hotel $hotel
    ) {
        return DepartmentResource::collection(
            $this->departments->initializeFromTemplates(
                $hotel,
                $request->validated()['codes']
            )
        );
    }

    public function show(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.view', $hotel);

        return new DepartmentResource(
            $department->load('parent')->loadCount([
                'memberships' => fn ($query) => $query->where('status', 'active'),

                'managers' => fn ($query) => $query->where('status', 'active'),
            ])
        );
    }

    public function update(
        UpdateDepartmentRequest $request,
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        return new DepartmentResource(
            $this->lifecycle->update(
                $hotel,
                $department,
                $request->validated()
            )
        );
    }

    public function activate(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.activate', $hotel);

        return new DepartmentResource(
            $this->lifecycle->activate($hotel, $department)
        );
    }

    public function deactivate(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.deactivate', $hotel);

        return new DepartmentResource(
            $this->lifecycle->deactivate($hotel, $department)
        );
    }

    public function destroy(
        Hotel $hotel,
        Department $department
    ) {
        $this->ensureHotel($hotel, $department);

        Gate::authorize('departments.archive', $hotel);

        $this->lifecycle->archive($hotel, $department);

        return response()->json([
            'success' => true,
            'message' => 'Department archived successfully.',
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
