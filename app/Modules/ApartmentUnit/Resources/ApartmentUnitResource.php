<?php

namespace App\Modules\ApartmentUnit\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApartmentUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'unit_code' => $this->unit_code,
            'unit_number' => $this->unit_number,
            'name' => $this->name,

            'category' => $this->whenLoaded(
                'category',
                function () {
                    return [
                        'public_id' => $this->category->public_id,
                        'name' => $this->category->name,
                        'category_code' => $this->category->category_code,
                        'bedrooms' => $this->category->bedrooms,
                        'bathrooms' => $this->category->bathrooms,
                    ];
                }
            ),

            'building' => $this->building,
            'floor' => $this->floor,
            'max_guests' => $this->max_guests,
            'size_sqm' => $this->size_sqm,
            'furnishing' => $this->furnishing,

            'operational_status' => $this->operational_status,

            'description' => $this->description,

            'display_order' => $this->display_order,

            'is_archived' => $this->trashed(),

            'created_at' => $this->created_at?->toISOString(),

            'updated_at' => $this->updated_at?->toISOString(),

            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
