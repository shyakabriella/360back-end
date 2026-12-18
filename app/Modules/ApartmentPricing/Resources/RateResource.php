<?php

namespace App\Modules\ApartmentPricing\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $target = $this->unit ?? $this->category;
        $value = $this->amount_minor;

        return $this->resource->only(['public_id', 'name', 'currency', 'kind', 'period', 'minimum_nights', 'start_date', 'end_date', 'active']) + [
            'scope' => $this->apartment_unit_id ? 'unit' : 'category', 'target' => $target->public_id, 'label' => $target->unit_number ?? $target->name,
            'amount' => $this->discount() || $this->currency === 'USD' ? sprintf('%d.%02d', intdiv($value, 100), $value % 100) : (string) $value,
        ];
    }
}
