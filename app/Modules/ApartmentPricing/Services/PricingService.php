<?php

namespace App\Modules\ApartmentPricing\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\ApartmentCategory;
use App\Models\ApartmentRate;
use App\Models\ApartmentRateHistory;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\ApartmentPricing\Resources\RateResource;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PricingService
{
    public function __construct(private ApartmentUnitService $units) {}

    public function rates(Hotel $hotel): Builder
    {
        return ApartmentRate::query()->where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id);
    }

    public function categories(Hotel $hotel): Builder
    {
        return ApartmentCategory::query()->where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id);
    }

    private function checkConflict(Hotel $hotel, ApartmentRate $rate): void
    {
        $query = $this->rates($hotel)->where('active', true)->where($rate->only(['apartment_unit_id', 'apartment_category_id', 'currency', 'period', 'kind']));
        if ($rate->exists) {
            $query->whereKeyNot($rate->id);
        }
        if ($rate->kind === 'extended') {
            $query->where('minimum_nights', $rate->minimum_nights);
        }
        if ($rate->start_date) {
            $query->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $rate->start_date));
        }
        if ($rate->end_date) {
            $query->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<', $rate->end_date));
        }
        if ($other = $query->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['start_date' => "Overlaps active rule “{$other->name}”. Adjust the dates or deactivate that rule."]);
        }
    }

    public function save(Hotel $hotel, User $actor, string $action, ?string $id = null, array $data = []): ApartmentRate
    {
        return DB::transaction(function () use ($hotel, $actor, $action, $id, $data) {
            Hotel::query()->lockForUpdate()->findOrFail($hotel->id);
            $rate = $id ? $this->rates($hotel)->lockForUpdate()->where('public_id', $id)->firstOrFail() : new ApartmentRate;
            $before = $id ? (new RateResource($rate->load('unit', 'category')))->resolve() : null;
            if ($data) {
                $unit = $data['scope'] === 'unit';
                $target = ($unit ? $this->units->query() : $this->categories($hotel))->where('public_id', $data['target'])->first();
                if (! $target) {
                    throw ValidationException::withMessages(['target' => 'Choose an existing apartment or category.']);
                }
                $rate->hotel_id = $hotel->id;
                $rate->organization_id = $hotel->organization_id;
                $rate->apartment_unit_id = $unit ? $target->id : null;
                $rate->apartment_category_id = $unit ? null : $target->id;
                foreach (['name', 'currency', 'period', 'kind', 'minimum_nights', 'start_date', 'end_date'] as $key) {
                    $rate->$key = $data[$key] ?? null;
                }
                $parts = explode('.', (string) $data['amount']);
                $rate->amount_minor = $rate->discount() || $rate->currency === 'USD' ? 100 * (int) $parts[0] + (int) str_pad($parts[1] ?? '', 2, '0') : (int) $parts[0];
                if (! $id) {
                    $rate->active = true;
                }
            } else {
                $rate->active = $action === 'activate';
                if ($rate->active && ($rate->unit ?? $rate->category)->trashed()) {
                    throw ValidationException::withMessages(['target' => 'The target has been archived.']);
                }
            }
            if ($rate->active) {
                $this->checkConflict($hotel, $rate);
            }
            $rate->save();
            $after = (new RateResource($rate->load('unit', 'category')))->resolve();
            ApartmentRateHistory::forceCreate(['apartment_rate_id' => $rate->id, 'user_id' => $actor->id, 'action' => $action, 'before' => $before, 'after' => $after]);
            ModuleOneAudit::record($actor, 'apartment-pricing.'.$action, $hotel->public_id, ['rate' => $rate->public_id, 'before' => $before, 'after' => $after]);

            return $rate;
        });
    }
}
