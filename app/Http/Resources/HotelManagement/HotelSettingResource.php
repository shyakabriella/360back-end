<?php

namespace App\Http\Resources\HotelManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HotelSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'language' => $this->language,
            'tax_rate' => $this->tax_rate,
            'service_charge_rate' => $this->service_charge_rate,
            'operations' => $this->operations,
            'updated_at' => $this->updated_at,
        ];
    }
}
