<?php

namespace App\Modules\Authentication\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthenticatedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'name' => $this->name,

            'email' => $this->email,

            'status' => $this->status,

            'email_verified_at' => $this->email_verified_at,

            'last_login_at' => $this->last_login_at,

            'must_change_password' => (bool) $this->must_change_password,

            'created_at' => $this->created_at,
        ];
    }
}
