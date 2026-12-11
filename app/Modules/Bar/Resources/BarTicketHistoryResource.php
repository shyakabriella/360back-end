<?php

namespace App\Modules\Bar\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class BarTicketHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['operation_id', 'event', 'actor_type', 'previous_status', 'new_status', 'reason', 'created_at']),
            'actor' => $this->whenLoaded('performedBy', fn () => $this->performedBy->name),
            'details' => Arr::except($this->details ?? [], ['previous_employee_id', 'current_employee_id']),
        ];
    }
}
