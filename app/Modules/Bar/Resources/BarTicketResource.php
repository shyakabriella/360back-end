<?php

namespace App\Modules\Bar\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarTicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'order_number' => $this->order_number,
            'table' => $this->table_name_snapshot,
            'station' => $this->whenLoaded('barStationProfile', fn () => $this->barStationProfile->preparationStation->public_id),
            'instructions' => $this->preparation_note,
            'items' => BarTicketItemResource::collection($this->whenLoaded('items')),
            'status' => $this->status,
            'priority' => $this->priority,
            'received_at' => $this->received_at?->toISOString(),
            'accepted_at' => $this->accepted_at?->toISOString(),
            'preparation_started_at' => $this->preparation_started_at?->toISOString(),
            'original_estimated_ready_at' => $this->original_estimated_ready_at?->toISOString(),
            'estimated_ready_at' => $this->estimated_ready_at?->toISOString(),
            'ready_at' => $this->ready_at?->toISOString(),
            'collected_at' => $this->collected_at?->toISOString(),
            'delayed' => $this->isDelayed(),
            'delay_seconds' => $this->isDelayed() ? max(
                $this->original_estimated_ready_at ? (int) $this->original_estimated_ready_at->diffInSeconds(now()) : 0,
                $this->estimated_ready_at ? (int) $this->estimated_ready_at->diffInSeconds(now()) : 0,
            ) : 0,
            'responsible_employee' => $this->whenLoaded('assignedTo', fn () => $this->assignedTo->name),
        ];
    }
}
