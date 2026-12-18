<?php

namespace App\Modules\ApartmentAvailability\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AvailabilityBlockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,

            'title' => $this->title,
            'maintenance_reference' => $this->resource->getAttribute('maintenance_reference'),

            'block_type' => $this->block_type,

            'block_type_label' => ucwords(
                str_replace('_', ' ', $this->block_type)
            ),

            'start_date' => $this->start_date->format('Y-m-d'),

            'end_date' => $this->end_date->format('Y-m-d'),

            'duration_days' => (int) $this->start_date
                ->diffInDays($this->end_date),

            'status' => $this->status,

            'reason' => $this->reason,

            'internal_notes' => $this->internal_notes,

            'unit' => $this->whenLoaded('unit', function () {
                return [
                    'public_id' => $this->unit->public_id,
                    'unit_number' => $this->unit->unit_number,
                    'unit_code' => $this->unit->unit_code,
                    'name' => $this->unit->name,
                    'category' => $this->unit->category?->name,
                ];
            }),

            'created_by' => $this->whenLoaded(
                'creator',
                fn () => $this->creator?->name
            ),

            'updated_by' => $this->whenLoaded(
                'updater',
                fn () => $this->updater?->name
            ),

            'cancelled_by' => $this->whenLoaded(
                'cancelledBy',
                fn () => $this->cancelledBy?->name
            ),

            'cancelled_at' => $this->cancelled_at?->toISOString(),

            'cancellation_reason' => $this->cancellation_reason,

            'created_at' => $this->created_at?->toISOString(),

            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
