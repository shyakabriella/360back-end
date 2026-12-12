<?php

namespace App\Modules\Outlet\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\Outlet\Resources\OutletResource;
use App\Modules\Outlet\Services\OutletAccess;
use App\Modules\Outlet\Services\OutletLifecycleService;
use App\Modules\Outlet\Services\OutletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OutletController extends Controller
{
    public function __construct(
        private OutletService $outlets,
        private OutletLifecycleService $lifecycle
    ) {}

    public function index(Request $request, Hotel $hotel)
    {
        Gate::authorize('outlets.view', $hotel);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'type' => [
                'nullable',
                Rule::in(array_keys(config('outlets.types'))),
            ],
            'status' => ['nullable', 'in:active,inactive'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $outlets = app(OutletAccess::class)->visible(Outlet::query(), $request->user(), $hotel)
            ->with('department:id,public_id')
            ->withCount([
                'serviceAreas' => fn ($query) => $query->where('status', 'active'),
                'memberships' => fn ($query) => $query->where('status', 'active'),
                'preparationStations' => fn ($query) => $query->where('status', 'active'),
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
                $data['type'] ?? null,
                fn ($query, $type) => $query->where('type', $type)
            )
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status)
            )
            ->orderBy('name')
            ->paginate($data['per_page'] ?? 20);

        return OutletResource::collection($outlets);
    }

    public function store(Request $request, Hotel $hotel)
    {
        Gate::authorize('outlets.create', $hotel);

        return (new OutletResource(
            $this->outlets->create($hotel, $request->all())
        ))->response()->setStatusCode(201);
    }

    public function show(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.view', $hotel, $outlet);

        return new OutletResource($outlet);
    }

    public function update(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeOutlet('outlets.update', $hotel, $outlet);

        return new OutletResource(
            $this->lifecycle->update(
                $hotel,
                $outlet,
                $request->all()
            )
        );
    }

    public function activate(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.activate', $hotel, $outlet);

        return new OutletResource(
            $this->lifecycle->activate($hotel, $outlet)
        );
    }

    public function deactivate(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.deactivate', $hotel, $outlet);

        return new OutletResource(
            $this->lifecycle->deactivate($hotel, $outlet)
        );
    }

    public function open(Hotel $hotel, Outlet $outlet)
    {
        $this->authorizeOutlet('outlets.open', $hotel, $outlet);

        return new OutletResource(
            $this->lifecycle->open($hotel, $outlet)
        );
    }

    public function close(
        Request $request,
        Hotel $hotel,
        Outlet $outlet
    ) {
        $this->authorizeOutlet('outlets.close', $hotel, $outlet);

        $request->validate([
            'temporary' => ['sometimes', 'boolean'],
        ]);

        return new OutletResource(
            $this->lifecycle->close(
                $hotel,
                $outlet,
                $request->boolean('temporary')
            )
        );
    }

    private function authorizeOutlet(
        string $permission,
        Hotel $hotel,
        Outlet $outlet
    ): void {
        app(OutletAccess::class)->authorize($permission, $hotel, $outlet);
    }
}
