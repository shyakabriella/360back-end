<?php

namespace App\Modules\Outlet\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OutletResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'code' => $this->code,
            'slug' => $this->slug,
            'type' => $this->type,
            'department_public_id' => $this->department?->public_id,
            'description' => $this->description,
            'phone' => $this->phone,
            'email' => $this->email,
            'seating_capacity' => $this->seating_capacity,
            'status' => $this->status,
            'operational_status' => $this->operational_status,
            'dine_in_enabled' => $this->dine_in_enabled,
            'takeaway_enabled' => $this->takeaway_enabled,
            'delivery_enabled' => $this->delivery_enabled,
            'qr_ordering_enabled' => $this->qr_ordering_enabled,
            'service_areas_count' => $this->whenCounted('serviceAreas'),
            'memberships_count' => $this->whenCounted('memberships'),
            'preparation_stations_count' => $this->whenCounted('preparationStations'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
