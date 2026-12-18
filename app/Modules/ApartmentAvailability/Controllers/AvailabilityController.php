<?php

namespace App\Modules\ApartmentAvailability\Controllers;

use App\Models\ApartmentUnit;
use App\Models\Hotel;
use App\Models\ReservationUnit;
use App\Modules\ApartmentAvailability\Requests\AvailabilityPeriodRequest;
use App\Modules\ApartmentAvailability\Services\AvailabilityCalendarService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class AvailabilityController
{
    public function __construct(
        private readonly AvailabilityCalendarService $calendar,
        private readonly ApartmentUnitService $units
    ) {}

    private function filters(
        Builder $query,
        array $data
    ): Builder {
        if (! empty($data['category_public_id'])) {
            $query->whereHas(
                'category',
                fn (Builder $category): Builder => $category->where(
                    'public_id',
                    $data['category_public_id']
                )
            );
        }

        if (! empty($data['unit_public_id'])) {
            $query->where(
                'public_id',
                $data['unit_public_id']
            );
        }

        if (! empty($data['search'])) {
            $search = '%'.trim($data['search']).'%';

            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('unit_number', 'like', $search)
                    ->orWhere('unit_code', 'like', $search)
                    ->orWhere('name', 'like', $search)
                    ->orWhere('building', 'like', $search);
            });
        }

        return $query;
    }

    private function unitData(ApartmentUnit $unit): array
    {
        return [
            'public_id' => $unit->public_id,
            'unit_number' => $unit->unit_number,
            'unit_code' => $unit->unit_code,
            'name' => $unit->name,
            'building' => $unit->building,
            'floor' => $unit->floor,
            'max_guests' => $unit->max_guests,
            'operational_status' => $unit->operational_status,

            'category' => [
                'public_id' => $unit->category?->public_id,
                'name' => $unit->category?->name,
                'bedrooms' => $unit->category?->bedrooms,
            ],
        ];
    }

    public function statistics(
        AvailabilityPeriodRequest $request,
        Hotel $hotel
    ): JsonResponse {
        $data = $request->validated();

        return response()->json([
            'data' => $this->calendar->statistics(
                $data['start_date'],
                $data['end_date']
            ),
            'scope' => 'property',
        ]);
    }

    public function search(
        AvailabilityPeriodRequest $request,
        Hotel $hotel
    ): JsonResponse {
        $data = $request->validated();

        $query = $this->calendar->availableUnits(
            $data['start_date'],
            $data['end_date']
        );

        $units = $this->filters($query, $data)
            ->paginate($data['per_page'] ?? 25);

        $units->through(
            fn (ApartmentUnit $unit): array => $this->unitData($unit)
        );

        return response()->json([
            'data' => $units->items(),

            'meta' => [
                'current_page' => $units->currentPage(),
                'last_page' => $units->lastPage(),
                'per_page' => $units->perPage(),
                'total' => $units->total(),
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
            ],
        ]);
    }

    public function calendar(
        AvailabilityPeriodRequest $request,
        Hotel $hotel
    ): JsonResponse {
        $data = $request->validated();

        $start = $data['start_date'];
        $end = $data['end_date'];

        $this->calendar->validatePeriod($start, $end);

        $query = $this->units->query()
            ->with('category');

        $units = $this->filters($query, $data)
            ->orderBy('display_order')
            ->orderBy('unit_number')
            ->paginate($data['per_page'] ?? 50);

        $unitIds = $units->getCollection()
            ->pluck('id');

        $blocks = $this->calendar
            ->overlappingBlocks($start, $end)
            ->whereIn('apartment_unit_id', $unitIds)
            ->orderBy('start_date')
            ->get()
            ->groupBy('apartment_unit_id');

        $bookings = ReservationUnit::occupied($hotel->id, $start, $end)->whereIn('apartment_unit_id', $unitIds)
            ->selectRaw('apartment_unit_id, booking.public_id, COALESCE(visit.start_date,booking.start_date) AS start_date, COALESCE(visit.end_date,booking.end_date) AS end_date, booking.status, visit.active_unit_id')->get()->groupBy('apartment_unit_id');
        $rows = $units->getCollection()->map(
            function (ApartmentUnit $unit) use ($blocks, $bookings): array {
                $stays = $bookings->get($unit->id, collect());
                $unitBlocks = $blocks->get(
                    $unit->id,
                    collect()
                );

                return [
                    ...$this->unitData($unit),

                    'available_for_period' => $unit->operational_status === 'active'
                        && $unitBlocks->isEmpty() && $stays->isEmpty(),

                    'blocks' => $unitBlocks->map(
                        fn ($block): array => [
                            'public_id' => $block->public_id,
                            'title' => $block->title,
                            'block_type' => $block->block_type,
                            'start_date' => $block->start_date
                                ->format('Y-m-d'),
                            'end_date' => $block->end_date
                                ->format('Y-m-d'),
                            'status' => $block->status,
                        ]
                    )->concat($stays->map(fn ($stay) => [
                        'public_id' => $stay->public_id, 'title' => $stay->status === 'pending' ? 'Temporary hold' : ($stay->active_unit_id ? 'Occupied' : 'Reserved'),
                        'block_type' => $stay->status === 'pending' ? 'hold' : ($stay->active_unit_id ? 'occupied' : 'reserved'), 'start_date' => $stay->start_date, 'end_date' => $stay->end_date, 'status' => 'active',
                    ]))->values(),
                ];
            }
        );

        return response()->json([
            'data' => $rows,

            'meta' => [
                'property' => $hotel->name,
                'timezone' => config(
                    'apartment_availability.timezone'
                ),
                'start_date' => $start,
                'end_date' => $end,
                'end_date_exclusive' => true,
                'current_page' => $units->currentPage(),
                'last_page' => $units->lastPage(),
                'per_page' => $units->perPage(),
                'total' => $units->total(),
            ],
        ]);
    }
}
