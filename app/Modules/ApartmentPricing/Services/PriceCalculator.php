<?php

namespace App\Modules\ApartmentPricing\Services;

use App\Models\ApartmentRate;
use App\Models\Hotel;
use App\Modules\ApartmentAvailability\Services\AvailabilityCalendarService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class PriceCalculator
{
    public function __construct(private PricingService $pricing, private ApartmentUnitService $units, private AvailabilityCalendarService $availability) {}

    public function quote(Hotel $hotel, array $input, ?int $exceptReservation = null, array $lockedLines = []): array
    {
        $unit = $this->units->find($input['unit_public_id']);
        $start = $input['start_date'];
        $end = $input['end_date'];
        if (! $this->availability->isAvailable($unit->public_id, $start, $end, $exceptReservation)) {
            throw ValidationException::withMessages(['unit_public_id' => 'Apartment unavailable for these dates.']);
        }
        $origin = CarbonImmutable::parse($start, 'Africa/Kigali');
        $finish = CarbonImmutable::parse($end, 'Africa/Kigali');
        $nights = (int) $origin->diffInDays($finish);
        $rates = $this->pricing->rates($hotel)->where('active', true)->where('currency', $input['currency'])->where('period', $input['period'])
            ->where(fn ($q) => $q->where('apartment_unit_id', $unit->id)->orWhere('apartment_category_id', $unit->apartment_category_id))
            ->get()->sortByDesc(fn (ApartmentRate $r) => ($r->apartment_unit_id ? 10000 : 0) + match ($r->kind) {
                'seasonal' => 3000,'weekend' => 2000,'promotion' => 1000,'extended' => $r->minimum_nights,default => 0
            });
        $lines = [];
        $subtotal = 0;
        $discount = 0;
        for ($day = $origin,$i = 1; $day < $finish; $day = $next,$i++) {
            $next = match ($input['period']) {
                'nightly' => $origin->addDays($i),'weekly' => $origin->addWeeks($i),'monthly' => $origin->addMonthsNoOverflow($i),'yearly' => $origin->addYearsNoOverflow($i)
            };
            if ($next > $finish) {
                throw ValidationException::withMessages(['end_date' => 'Choose whole rental periods. The next valid checkout is '.$next->toDateString().'.']);
            }
            $from = $day->toDateString();
            $to = $next->toDateString();
            if (isset($lockedLines[$from]) && $lockedLines[$from]['to'] === $to) {
                $line = $lockedLines[$from];
                $lines[] = $line;
                $subtotal += $line['amount'];
                $discount += $line['discount'];

                continue;
            }
            $eligible = $rates->filter(fn (ApartmentRate $r) => (! $r->start_date || $r->start_date <= $from) && (! $r->end_date || $r->end_date >= $to) && ($r->kind !== 'weekend' || $day->isWeekend()));
            $rate = $eligible->first(fn (ApartmentRate $r) => ! $r->discount());
            if (! $rate) {
                throw ValidationException::withMessages(['period' => "No matching rate covers $from through $to in ".$input['currency'].'.']);
            }
            if ($nights < $rate->minimum_nights) {
                throw ValidationException::withMessages(['start_date' => "{$rate->name} requires at least {$rate->minimum_nights} nights."]);
            }
            $offer = $eligible->first(fn (ApartmentRate $r) => $r->discount() && $nights >= $r->minimum_nights);
            $amount = $rate->amount_minor;
            $saved = intdiv($amount * ($offer?->amount_minor ?? 0) + 5000, 10000);
            $subtotal += $amount;
            $discount += $saved;
            $lines[] = ['from' => $from, 'to' => $to, 'rate' => $rate->name, 'kind' => $rate->kind, 'scope' => $rate->apartment_unit_id ? 'unit' : 'category', 'amount' => $amount, 'offer' => $offer?->name, 'basis_points' => $offer?->amount_minor, 'discount' => $saved, 'total' => $amount - $saved];
        }

        return ['currency' => $input['currency'], 'period' => $input['period'], 'nights' => $nights, 'lines' => $lines, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount, 'minor_units' => $input['currency'] === 'USD' ? 2 : 0];
    }
}
