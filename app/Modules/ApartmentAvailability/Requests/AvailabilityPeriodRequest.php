<?php

namespace App\Modules\ApartmentAvailability\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after:start_date',
            ],

            'category_public_id' => [
                'nullable',
                'string',
                'ulid',
            ],

            'unit_public_id' => [
                'nullable',
                'string',
                'ulid',
            ],

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ];
    }
}
