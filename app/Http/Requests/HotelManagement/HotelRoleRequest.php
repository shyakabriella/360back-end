<?php

namespace App\Http\Requests\HotelManagement;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HotelRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('manage', [$this->route('hotel'), $this->isMethod('POST') ? 'roles.create' : 'roles.update']);

        return true;
    }

    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'required', 'string', 'max:255'],
            'slug' => $this->isMethod('POST') ? ['required', 'regex:/^[a-z][a-z0-9_]*$/', 'max:100'] : ['prohibited'],
            'description' => [$presence, 'required', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
            'permissions' => ['sometimes', 'present', 'array', 'list', 'max:20'],
            'permissions.*' => ['required', 'string', 'max:100', 'distinct:strict'],
            'hotel_id' => ['prohibited'],
            'scope' => ['prohibited'],
        ];
    }
}
