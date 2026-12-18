<?php

namespace App\Modules\ApartmentUnit\Controllers;

use App\Models\Hotel;
use App\Modules\ApartmentUnit\Requests\ApartmentUnitRequest;
use App\Modules\ApartmentUnit\Resources\ApartmentUnitResource;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ApartmentUnitController
{
    public function __construct(
        private readonly ApartmentUnitService $service
    ) {}

    public function index(
        Request $request,
        Hotel $hotel
    ) {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],

            'category_public_id' => [
                'nullable',
                'ulid',
            ],

            'operational_status' => [
                'nullable',
                Rule::in(config('apartment_units.statuses')),
            ],

            'furnishing' => [
                'nullable',
                Rule::in(config('apartment_units.furnishing')),
            ],

            'building' => [
                'nullable',
                'string',
                'max:100',
            ],

            'floor' => [
                'nullable',
                'string',
                'max:100',
            ],

            'archived' => [
                'nullable',
                'boolean',
            ],

            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],

            'page' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $query = $this->service
            ->query()
            ->with('category');

        if ($request->boolean('archived')) {
            $query->onlyTrashed();
        }

        if (filled($data['search'] ?? null)) {
            $search = trim($data['search']);

            $query->where(function ($q) use ($search) {
                $q->where(
                    'unit_number',
                    'like',
                    '%'.$search.'%'
                )->orWhere(
                    'unit_code',
                    'like',
                    '%'.$search.'%'
                )->orWhere(
                    'name',
                    'like',
                    '%'.$search.'%'
                )->orWhere(
                    'building',
                    'like',
                    '%'.$search.'%'
                );
            });
        }

        if (! empty($data['category_public_id'])) {
            $query->whereHas(
                'category',
                function ($q) use ($data) {
                    $q->where(
                        'public_id',
                        $data['category_public_id']
                    );
                }
            );
        }

        foreach ([
            'operational_status',
            'furnishing',
            'building',
            'floor',
        ] as $field) {
            if (filled($data[$field] ?? null)) {
                $query->where($field, $data[$field]);
            }
        }

        $units = $query
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate($data['per_page'] ?? 10)
            ->withQueryString();

        return ApartmentUnitResource::collection($units);
    }

    public function statistics(Hotel $hotel)
    {
        return response()->json([
            'success' => true,
            'data' => $this->service->statistics(),
        ]);
    }

    public function store(
        ApartmentUnitRequest $request,
        Hotel $hotel
    ) {
        $unit = $this->service->create(
            $request->validated(),
            $request->user()
        );

        return (new ApartmentUnitResource($unit))
            ->additional([
                'success' => true,
                'message' => 'Apartment unit registered successfully.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(
        Hotel $hotel,
        string $unit
    ) {
        $record = $this->service
            ->find($unit)
            ->load('category');

        return new ApartmentUnitResource($record);
    }

    public function update(
        ApartmentUnitRequest $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validated();

        abort_if(
            empty($data),
            422,
            'Provide apartment unit information to update.'
        );

        $record = $this->service->update(
            $unit,
            $data,
            $request->user()
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Apartment unit updated successfully.',
            ]);
    }

    public function activate(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $record = $this->service->changeStatus(
            $unit,
            'active',
            $request->user(),
            $data['reason'] ?? null
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Apartment unit activated.',
            ]);
    }

    public function deactivate(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $record = $this->service->changeStatus(
            $unit,
            'inactive',
            $request->user(),
            $data['reason']
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Apartment unit deactivated.',
            ]);
    }

    public function maintenance(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'operational_status' => [
                'required',
                Rule::in([
                    'maintenance',
                    'out_of_service',
                ]),
            ],

            'reason' => [
                'required',
                'string',
                'max:500',
            ],
        ]);

        $record = $this->service->changeStatus(
            $unit,
            $data['operational_status'],
            $request->user(),
            $data['reason']
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Operational status updated.',
            ]);
    }

    public function destroy(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->service->archive(
            $unit,
            $request->user(),
            $data['reason'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Apartment unit archived successfully.',
        ]);
    }

    public function restore(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $record = $this->service->restore(
            $unit,
            $request->user()
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Apartment unit restored successfully.',
            ]);
    }

    public function reorder(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'display_order' => [
                'required',
                'integer',
                'min:0',
                'max:2147483647',
            ],
        ]);

        $record = $this->service->reorder(
            $unit,
            (int) $data['display_order'],
            $request->user()
        );

        return (new ApartmentUnitResource($record))
            ->additional([
                'success' => true,
                'message' => 'Display order updated.',
            ]);
    }

    public function history(
        Request $request,
        Hotel $hotel,
        string $unit
    ) {
        $data = $request->validate([
            'per_page' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $record = $this->service->query()
            ->withTrashed()
            ->where('public_id', $unit)
            ->firstOrFail();

        $history = $record->histories()
            ->with('performedBy:id,name')
            ->latest('id')
            ->paginate($data['per_page'] ?? 15);

        $history->through(function ($item) {
            return [
                'public_id' => $item->public_id,
                'action' => $item->action,

                'previous_status' => $item->previous_status,

                'new_status' => $item->new_status,

                'reason' => $item->reason,
                'changes' => $item->changes,

                'performed_by' => $item->performedBy?->name,

                'created_at' => $item->created_at?->toISOString(),
            ];
        });

        return response()->json($history);
    }
}
