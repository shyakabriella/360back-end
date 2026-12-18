<?php

namespace App\Modules\ApartmentPricing\Requests;

use App\Models\ApartmentRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RateRequest extends FormRequest
{
    public function rules(): array
    {
        $discount = in_array($this->input('kind'), ApartmentRate::DISCOUNTS, true);
        $dated = $this->input('kind') === 'seasonal' ? 'required' : 'nullable';

        return [
            'name' => 'required|string|max:120',
            'scope' => 'required|in:category,unit', 'target' => 'required|ulid',
            'kind' => 'required|in:base,weekend,seasonal,promotion,extended',
            'period' => ['required', 'in:'.ApartmentRate::PERIODS, Rule::when($this->input('kind') === 'weekend', 'in:nightly')],
            'currency' => 'required|in:RWF,USD',
            'amount' => ['required', 'numeric', 'gt:0', $discount ? 'max:100' : 'max:9999999999', $discount || $this->input('currency') === 'USD' ? 'regex:/^\d{1,10}(\.\d{1,2})?$/D' : 'regex:/^\d{1,10}$/D'],
            'minimum_nights' => ['required', 'integer', 'max:366', $this->input('kind') === 'extended' ? 'min:2' : 'min:1'],
            'start_date' => [$dated, 'date_format:Y-m-d'],
            'end_date' => [$dated, 'date_format:Y-m-d', Rule::when($this->filled('start_date'), 'after:start_date')],
            'active' => 'prohibited', 'hotel_id' => 'prohibited', 'organization_id' => 'prohibited',
        ];
    }
}
