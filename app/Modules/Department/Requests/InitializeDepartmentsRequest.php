<?php

namespace App\Modules\Department\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InitializeDepartmentsRequest extends FormRequest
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
            'codes' => [
                'required', 'array', 'min:1', 'max:100',
            ],

            'codes.*' => [
                'required', 'string', 'max:30', 'distinct',
            ],
        ];
    }
}
