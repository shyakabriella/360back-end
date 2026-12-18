<?php

namespace App\Modules\ApartmentFrontDesk\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ArrivalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'unit_id' => 'required|ulid', 'verified' => 'required|accepted', 'assignment_confirmed' => 'required|accepted',
            'identity_type' => 'required|in:national_id,passport', 'identity_number' => 'required|string|max:100',
            'document' => 'nullable|file|mimes:jpeg,jpg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:4096',
            'keys' => 'required|string|max:250', 'companions' => 'nullable|array|max:100', 'companions.*' => 'required|string|max:160|distinct:ignore_case',
            'requests' => 'nullable|string|max:4000', 'notes' => 'nullable|string|max:4000',
            'reason' => 'nullable|string|max:1000', 'charge_minor' => 'nullable|integer|min:1|max:999999999999', 'charge_reason' => 'required_with:charge_minor|nullable|string|max:500',
        ];
    }
}
