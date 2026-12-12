<?php

namespace App\Http\Resources\HotelManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'scope' => $this->scope,
            'status' => $this->status,
            'is_system' => $this->hotel_id === null,
            'can_update' => (bool) ($this->resource->getAttribute('can_update') ?? false),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('slug')->values()),
        ];
    }
}
