<?php

namespace App\Http\Requests\HotelManagement;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['country', 'code'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Str::upper($this->input($field))]);
            }
        }
    }

    public function authorize(): bool
    {
        if ($this->routeIs('module01.organizations.*')) {
            if ($this->isMethod('POST')) {
                Gate::authorize('create', Organization::class);
            } else {
                Gate::authorize('manage', [$this->route('organization'), 'organizations.update']);
            }
        } elseif (! $this->isMethod('POST')) {
            Gate::authorize('manage', [$this->route('hotel'), 'hotels.update']);
        }

        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $contact = [
            'name' => [$required, 'required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url:http,https', 'max:2048'],
            'country' => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'status' => ['prohibited'],
            'public_id' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'hotel_id' => ['prohibited'],
        ];

        if ($this->routeIs('module01.organizations.*')) {
            return $contact + [
                'type' => [$required, 'required', Rule::in(['independent', 'group'])],
                'legal_name' => ['nullable', 'string', 'max:255'],
                'registration_number' => ['nullable', 'string', 'max:255'],
            ];
        }

        return $contact + [
            'organization' => $this->isMethod('POST') ? ['required', 'ulid'] : ['prohibited'],
            'code' => [$required, 'required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/'],
            'business_type' => [$required, 'required', Rule::in(['hotel', 'restaurant', 'bar', 'resort'])],
            'logo_url' => ['nullable', 'url:https', 'max:2048'],
            'province' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'sector' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
