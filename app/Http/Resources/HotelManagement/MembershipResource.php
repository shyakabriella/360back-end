<?php

namespace App\Http\Resources\HotelManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MembershipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'name' => $this->user->name,
            'roles' => $this->whenLoaded('grants', fn () => $this->grants->map(fn ($grant) => $grant->role->public_id)->values()),
        ];
    }
}
