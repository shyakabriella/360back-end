<?php

namespace App\Modules\ApartmentFrontDesk\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DepartureRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'confirmed' => 'required|accepted', 'keys_returned' => 'required|boolean', 'condition' => 'required|string|max:2000', 'damage' => 'nullable|string|max:2000', 'missing' => 'nullable|string|max:2000',
            'reason' => 'nullable|string|max:1000', 'charge_minor' => 'nullable|integer|min:1|max:999999999999', 'charge_reason' => 'required_with:charge_minor|nullable|string|max:500',
        ];
    }
}
