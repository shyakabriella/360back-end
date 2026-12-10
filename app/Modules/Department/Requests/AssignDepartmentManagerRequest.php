<?php

namespace App\Modules\Department\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignDepartmentManagerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(
            'departments.managers.assign',
            $this->route('hotel')
        );
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
