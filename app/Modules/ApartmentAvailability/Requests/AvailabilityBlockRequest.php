<?php

namespace App\Modules\ApartmentAvailability\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AvailabilityBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST')
            ? 'required'
            : 'sometimes';

        return [
            'unit_public_id' => [
                $this->isMethod('POST')
                    ? 'required'
                    : 'prohibited',
                'string',
                'ulid',
            ],

            'title' => [
                $required,
                'filled',
                'string',
                'max:200',
            ],

            'block_type' => [
                $required,
                'filled',
                Rule::in(
                    config('apartment_availability.block_types')
                ),
            ],

            'start_date' => [
                $required,
                'filled',
                'date_format:Y-m-d',
            ],

            'end_date' => [
                $required,
                'filled',
                'date_format:Y-m-d',
            ],

            'reason' => [
                $required,
                'filled',
                'string',
                'max:5000',
            ],

            'internal_notes' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'status' => ['prohibited'],
            'hotel_id' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'],
            'cancelled_by' => ['prohibited'],
            'cancelled_at' => ['prohibited'],
        ];
    }
}
