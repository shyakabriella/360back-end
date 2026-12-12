<?php

namespace App\Http\Requests\HotelManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manage', [$this->route('hotel'), 'hotels.settings.update']);

        return true;
    }

    public function rules(): array
    {
        return [
            'currency' => ['sometimes', 'required', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'language' => ['sometimes', 'required', 'regex:/^[a-z]{2,3}(?:-[A-Z]{2})?$/'],
            'tax_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'service_charge_rate' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'operations' => ['sometimes', 'required', 'array:accepts_orders,prices_include_tax,check_in_time,check_out_time'],
            'operations.accepts_orders' => ['boolean'],
            'operations.prices_include_tax' => ['boolean'],
            'operations.check_in_time' => ['date_format:H:i'],
            'operations.check_out_time' => ['date_format:H:i'],
        ];
    }
}
