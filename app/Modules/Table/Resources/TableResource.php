<?php

namespace App\Modules\Table\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TableResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'name' => $this->name,
            'code' => $this->code,
            'capacity' => $this->capacity,
            'shape' => $this->shape,
            'status' => $this->status,
            'service_status' => $this->service_status,
            'qr_ordering_enabled' => $this->qr_ordering_enabled,
            'is_available' => $this->isAvailable(),
            'sort_order' => $this->sort_order,
            'position_x' => $this->position_x,
            'position_y' => $this->position_y,
            'description' => $this->description,

            'service_area' => $this->whenLoaded(
                'serviceArea',
                fn () => [
                    'public_id' => $this->serviceArea->public_id,
                    'name' => $this->serviceArea->name,
                    'code' => $this->serviceArea->code,
                ]
            ),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
