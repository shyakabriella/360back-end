<?php

namespace App\Modules\Bar\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarStationProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'station' => $this->whenLoaded('preparationStation', fn () => [
                'public_id' => $this->preparationStation->public_id,
                'name' => $this->preparationStation->name,
                'type' => $this->preparationStation->type,
            ]),
            ...$this->only(['status', 'operational_status', 'maximum_concurrent_tickets', 'default_preparation_minutes',
                'acceptance_required', 'estimate_required', 'automatic_priority_enabled']),
        ];
    }
}
