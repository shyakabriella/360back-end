<?php

namespace App\Modules\ApartmentUnit\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApartmentUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('unit_number'))) {
            $this->merge([
                'unit_number' => mb_strtoupper(
                    trim($this->input('unit_number'))
                ),
            ]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST')
            ? 'required'
            : 'sometimes';

        return [
            'category_public_id' => [
                $required,
                'required',
                'string',
                'ulid',
            ],

            'unit_number' => [
                $required,
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9][A-Z0-9 ._-]*$/',
            ],

            'name' => [
                'nullable',
                'string',
                'max:255',
            ],

            'building' => [
                'nullable',
                'string',
                'max:100',
            ],

            'floor' => [
                'nullable',
                'string',
                'max:100',
            ],

            'max_guests' => [
                'nullable',
                'integer',
                'min:1',
                'max:65535',
            ],

            'size_sqm' => [
                'nullable',
                'numeric',
                'decimal:0,2',
                'min:0.01',
                'max:9999999.99',
            ],

            'furnishing' => [
                'nullable',
                Rule::in(config('apartment_units.furnishing')),
            ],

            'description' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'internal_notes' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'hotel_id' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'unit_code' => ['prohibited'],
            'operational_status' => ['prohibited'],
            'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_public_id.required' => 'Please select an apartment category.',

            'unit_number.required' => 'Please enter the apartment unit number.',

            'unit_number.regex' => 'Enter a valid apartment unit number.',

            'max_guests.min' => 'Maximum guests must be at least one.',

            'size_sqm.min' => 'Apartment size must be greater than zero.',
        ];
    }
}
