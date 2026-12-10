<?php

namespace App\Modules\Department\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(
            'departments.create',
            $this->route('hotel')
        );
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],

            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
            ],

            'description' => [
                'nullable', 'string', 'max:5000',
            ],

            'parent_public_id' => [
                'nullable', 'ulid',
            ],
        ];
    }
}
