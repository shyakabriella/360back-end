<?php

namespace App\Modules\ApartmentAvailability\Controllers;

use App\Models\Hotel;
use App\Models\MaintenanceTicket;
use App\Modules\ApartmentAvailability\Requests\AvailabilityBlockRequest;
use App\Modules\ApartmentAvailability\Resources\AvailabilityBlockResource;
use App\Modules\ApartmentAvailability\Services\AvailabilityBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AvailabilityBlockController
{
    public function __construct(
        private readonly AvailabilityBlockService $service
    ) {}

    public function index(
        Request $request,
        Hotel $hotel
    ): AnonymousResourceCollection {
        $data = $request->validate([
            'status' => [
                'nullable',
                Rule::in(['active', 'cancelled']),
            ],
            'block_type' => [
                'nullable',
                Rule::in(
                    config('apartment_availability.block_types')
                ),
            ],
            'unit_public_id' => ['nullable', 'ulid'],
            'start_date' => [
                'required_with:end_date',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required_with:start_date',
                'date_format:Y-m-d',
                'after:start_date',
            ],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $query = $this->service->query()
            ->with([
                'unit.category',
                'creator',
                'updater',
                'cancelledBy',
            ]);

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (! empty($data['block_type'])) {
            $query->where('block_type', $data['block_type']);
        }

        if (! empty($data['unit_public_id'])) {
            $query->whereHas(
                'unit',
                fn ($unit) => $unit->where(
                    'public_id',
                    $data['unit_public_id']
                )
            );
        }

        if (! empty($data['start_date'])) {
            $query->where('start_date', '<', $data['end_date'])
                ->where('end_date', '>', $data['start_date']);
        }

        return AvailabilityBlockResource::collection(
            $query->orderByDesc('start_date')
                ->orderByDesc('id')
                ->paginate($data['per_page'] ?? 25)
        );
    }

    public function store(
        AvailabilityBlockRequest $request,
        Hotel $hotel
    ): JsonResponse {
        $block = $this->service->create(
            $request->validated(),
            $request->user()
        );

        return (new AvailabilityBlockResource($block))
            ->additional([
                'message' => 'Availability block created successfully.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(
        Hotel $hotel,
        string $block
    ): AvailabilityBlockResource {
        $record = $this->service->find($block);
        $record->setAttribute('maintenance_reference', MaintenanceTicket::where('availability_block_id', $record->id)->value('reference'));

        return new AvailabilityBlockResource($record);
    }

    public function update(
        AvailabilityBlockRequest $request,
        Hotel $hotel,
        string $block
    ): AvailabilityBlockResource {
        return (new AvailabilityBlockResource(
            $this->service->update(
                $block,
                $request->validated(),
                $request->user()
            )
        ))->additional([
            'message' => 'Availability block updated successfully.',
        ]);
    }

    public function cancel(
        Request $request,
        Hotel $hotel,
        string $block
    ): AvailabilityBlockResource {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'max:5000',
            ],
        ]);

        return (new AvailabilityBlockResource(
            $this->service->cancel(
                $block,
                $data['reason'],
                $request->user()
            )
        ))->additional([
            'message' => 'Availability block cancelled successfully.',
        ]);
    }

    public function history(
        Request $request,
        Hotel $hotel,
        string $block
    ): JsonResponse {
        $data = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ]);

        $history = $this->service->histories($block)
            ->paginate($data['per_page'] ?? 25);

        $history->through(
            fn ($item): array => [
                'public_id' => $item->public_id,
                'action' => $item->action,
                'previous_values' => $item->previous_values,
                'new_values' => $item->new_values,
                'reason' => $item->reason,
                'performed_by' => $item->performer?->name,
                'created_at' => $item->created_at?->toISOString(),
            ]
        );

        return response()->json([
            'data' => $history->items(),

            'meta' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
            ],
        ]);
    }
}
