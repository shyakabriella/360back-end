<?php

namespace App\Modules\Department\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(
            'departments.update',
            $this->route('hotel')
        );
    }

    public function rules(): array
    {
        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:150',
            ],

            'code' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],

            'description' => [
                'sometimes', 'nullable', 'string', 'max:5000',
            ],

            'parent_public_id' => [
                'sometimes', 'nullable', 'ulid',
            ],

            'sort_order' => [
                'sometimes', 'integer', 'min:0', 'max:100000',
            ],
        ];
    }
}
