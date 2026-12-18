<?php

namespace App\Modules\ApartmentReservation\Services;

use App\Models\ApartmentReservation;
use App\Models\ApartmentUnit;
use App\Models\Hotel;
use App\Models\ReservationUnit;
use App\Modules\ApartmentAvailability\Services\AvailabilityCalendarService;
use App\Modules\ApartmentPricing\Services\PriceCalculator;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ReservationInventory
{
    public function __construct(private AvailabilityCalendarService $availability, private ApartmentUnitService $units, private PriceCalculator $calculator) {}

    public function eligible(Hotel $hotel, array $data, ?ApartmentReservation $editing): array
    {
        $units = $this->availability->availableUnits($data['start_date'], $data['end_date'], null, $editing?->id)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))->get();
        $options = [];
        $missing = 0;
        foreach ($units as $unit) {
            try {
                $options[] = $this->quote($hotel, $unit, $data, $editing);
            } catch (ValidationException) {
                $missing++;
            }
        }

        return ['data' => $options, 'unpriced' => $missing];
    }

    private function quote(Hotel $hotel, ApartmentUnit $unit, array $data, ?ApartmentReservation $editing): array
    {
        $previous = $editing?->rooms->firstWhere('apartment_unit_id', $unit->id)?->quote;
        $same = $previous && $editing->currency === $data['currency'] && $editing->period === $data['period'] && $editing->start_date === $data['start_date'];
        if ($same && $editing->end_date === $data['end_date']) {
            return $previous;
        }
        $extend = $same && $editing->status === 'confirmed' && $editing->end_date < $data['end_date'];
        $input = ['unit_public_id' => $unit->public_id] + $data;
        $locked = $extend ? array_column($previous['lines'], null, 'from') : [];
        $quote = $this->calculator->quote($hotel, $input, $editing?->id, $locked);
        if ($quote['total'] <= 0) {
            throw ValidationException::withMessages(['period' => 'A positive configured charge is required for every apartment.']);
        }
        $quote['unit'] = ['public_id' => $unit->public_id, 'unit_number' => $unit->unit_number, 'category' => $unit->category->name, 'category_id' => $unit->category->public_id, 'capacity' => $unit->max_guests ?? $unit->category->max_guests];

        return $quote;
    }

    public function lock(array $ids, string $start, string $end, ?int $except): Collection
    {
        $this->availability->validatePeriod($start, $end);
        $units = $this->units->query()->whereIn('public_id', $ids)->where('operational_status', 'active')->whereHas('category', fn ($q) => $q->where('is_active', true))->with('category')->orderBy('id')->lockForUpdate()->get();
        if (count($ids) !== $units->count() ||
        $this->availability->overlappingBlocks($start, $end)->whereIn('apartment_unit_id', $units->modelKeys())->lockForUpdate()->first() ||
        ReservationUnit::occupied($this->units->property()->id, $start, $end, $except)->whereIn('apartment_unit_id', $units->modelKeys())->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['unit_ids' => 'An apartment is no longer available. Refresh the dates and choose again.']);
        }

        return $units;
    }

    public function prices(Hotel $hotel, array $data, ?ApartmentReservation $booking): array
    {
        $units = $this->lock($data['unit_ids'], $data['start_date'], $data['end_date'], $booking?->id);
        $capacity = $units->map(fn ($u) => $u->max_guests ?? $u->category->max_guests);
        if (! $capacity->containsStrict(null) && $capacity->sum() < $data['adults'] + $data['children']) {
            throw ValidationException::withMessages(['adults' => 'The guest count exceeds the selected apartment capacity.']);
        }
        $prices = [];
        foreach ($units as $unit) {
            $prices[$unit->id] = $this->quote($hotel, $unit, $data, $booking);
        }

        return $prices;
    }
}
