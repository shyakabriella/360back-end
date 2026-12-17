<?php

namespace App\Modules\Authentication\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->user())],
            'current_password' => [Rule::requiredIf($this->email !== $this->user()->email), 'nullable', 'string', 'max:255'],
            'role' => 'prohibited', 'permissions' => 'prohibited', 'organization_id' => 'prohibited', 'status' => 'prohibited',
        ];
    }
}
