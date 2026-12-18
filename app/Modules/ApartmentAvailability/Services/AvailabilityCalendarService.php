<?php

namespace App\Modules\ApartmentAvailability\Services;

use App\Models\ApartmentAvailabilityBlock;
use App\Models\ApartmentUnit;
use App\Models\Hotel;
use App\Models\ReservationUnit;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class AvailabilityCalendarService
{
    public function __construct(
        private readonly ApartmentUnitService $units
    ) {}

    public function property(): Hotel
    {
        return $this->units->property();
    }

    public function validatePeriod(
        string $startDate,
        string $endDate
    ): void {
        $timezone = config(
            'apartment_availability.timezone',
            'Africa/Kigali'
        );

        validator([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ], [
            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after:start_date',
            ],
        ])->validate();

        $start = CarbonImmutable::parse(
            $startDate,
            $timezone
        )->startOfDay();

        $end = CarbonImmutable::parse(
            $endDate,
            $timezone
        )->startOfDay();

        $maximum = (int) config(
            'apartment_availability.maximum_calendar_days',
            366
        );

        if ($start->diffInDays($end) > $maximum) {
            throw ValidationException::withMessages([
                'end_date' => [
                    "The requested period cannot exceed {$maximum} days.",
                ],
            ]);
        }
    }

    public function blocks(): Builder
    {
        $property = $this->property();

        return ApartmentAvailabilityBlock::query()
            ->where(
                'organization_id',
                $property->organization_id
            )
            ->where(
                'hotel_id',
                $property->id
            );
    }

    public function overlappingBlocks(
        string $startDate,
        string $endDate
    ): Builder {
        $this->validatePeriod(
            $startDate,
            $endDate
        );

        return $this->blocks()
            ->where('status', 'active')
            ->where('start_date', '<', $endDate)
            ->where('end_date', '>', $startDate);
    }

    public function hasConflict(
        ApartmentUnit $unit,
        string $startDate,
        string $endDate,
        ?int $ignoreBlockId = null, ?int $exceptReservation = null
    ): bool {
        $property = $this->property();

        abort_unless(
            $unit->hotel_id === $property->id
            && $unit->organization_id === $property->organization_id,
            404
        );

        return ReservationUnit::occupied($property->id, $startDate, $endDate, $exceptReservation)->where('apartment_unit_id', $unit->id)->exists() || $this->overlappingBlocks(
            $startDate,
            $endDate
        )
            ->where('apartment_unit_id', $unit->id)
            ->when(
                $ignoreBlockId !== null,
                fn (Builder $query): Builder => $query->where('id', '!=', $ignoreBlockId)
            )
            ->exists();
    }

    public function isAvailable(
        string $unitPublicId,
        string $startDate,
        string $endDate, ?int $exceptReservation = null
    ): bool {
        $this->validatePeriod(
            $startDate,
            $endDate
        );

        $unit = $this->units->find($unitPublicId);

        if ($unit->operational_status !== 'active') {
            return false;
        }

        return ! $this->hasConflict(
            $unit,
            $startDate,
            $endDate, null, $exceptReservation
        );
    }

    public function availableUnits(
        string $startDate,
        string $endDate,
        ?string $categoryPublicId = null, ?int $exceptReservation = null
    ): Builder {
        $blockedUnits = $this->overlappingBlocks(
            $startDate,
            $endDate
        )->select('apartment_unit_id');

        return $this->units->query()
            ->where('operational_status', 'active')
            ->whereNotIn('id', $blockedUnits)
            ->whereNotIn('id', ReservationUnit::occupied($this->property()->id, $startDate, $endDate, $exceptReservation)->select('apartment_unit_id'))
            ->when(
                $categoryPublicId !== null,
                fn (Builder $query): Builder => $query->whereHas(
                    'category',
                    fn (Builder $category): Builder => $category->where(
                        'public_id',
                        $categoryPublicId
                    )
                )
            )
            ->with('category')
            ->orderBy('display_order')
            ->orderBy('unit_number');
    }

    public function statistics(
        string $startDate,
        string $endDate
    ): array {
        $this->validatePeriod(
            $startDate,
            $endDate
        );

        $units = $this->units->query();

        $total = (clone $units)->count();

        $active = (clone $units)
            ->where('operational_status', 'active')
            ->count();

        $maintenance = (clone $units)
            ->where('operational_status', 'maintenance')
            ->count();

        $inactive = (clone $units)
            ->where('operational_status', 'inactive')
            ->count();

        $outOfService = (clone $units)
            ->where('operational_status', 'out_of_service')
            ->count();

        $available = $this->availableUnits(
            $startDate,
            $endDate
        )->count();

        $blocked = $active - $available;

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'total_units' => $total,
            'active_units' => $active,
            'available_units' => $available,
            'blocked_units' => $blocked,
            'maintenance_units' => $maintenance,
            'inactive_units' => $inactive,
            'out_of_service_units' => $outOfService,
            'unavailable_units' => $total - $available,
            'availability_percentage' => $total > 0
                ? round(($available / $total) * 100, 2)
                : 0,
        ];
    }
}
