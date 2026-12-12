<?php

namespace App\Http\Requests\HotelManagement;

use App\Models\Hotel;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($id = $this->route('hotel')) {
            $tenant = Hotel::query()->where('public_id', $id)->firstOrFail();
            Gate::authorize('manage', [$tenant, 'hotels.members.assign']);
        } else {
            $tenant = Organization::query()->where('public_id', $this->route('organization'))->firstOrFail();
            Gate::authorize('manage', [$tenant, 'organizations.members.assign']);
        }
        $this->attributes->set('module01.tenant', $tenant);

        return true;
    }

    public function rules(): array
    {
        $hotel = $this->route('hotel') !== null;

        return [
            'email' => $this->isMethod('POST') && ! $hotel ? ['required', 'email', 'max:255'] : ['prohibited'],
            'organization_member' => $this->isMethod('POST') && $hotel ? ['required', 'ulid'] : ['prohibited'],
            'roles' => [$hotel ? 'required' : 'present', 'array', 'list', $hotel ? 'min:1' : 'min:0', 'max:20'],
            'roles.*' => ['required', 'ulid', 'distinct:ignore_case'],
            'status' => ['prohibited'],
            'user_id' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'hotel_id' => ['prohibited'],
        ];
    }
}
