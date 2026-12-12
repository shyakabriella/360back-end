<?php

namespace App\Modules\ServiceTime\Resources;

use App\Modules\ServiceTime\Services\Timing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TargetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'measurement_type' => $this->measurement_type,
            'category' => $this->category,
            'duration_seconds' => $this->duration_seconds,
            'active' => (bool) $this->active,
            'scope' => match (true) {
                $this->station_id !== null => 'station',
                $this->department_id !== null => 'department',
                $this->outlet_id !== null => 'outlet',
                $this->hotel_id !== null => 'hotel',
                default => 'system',
            },
            'outlet' => $this->outlet_public_id ?? null,
            'department' => $this->department_public_id ?? null,
            'station' => $this->station_public_id ?? null,
            'effective_at' => Timing::instant($this->effective_at)->toIso8601String(),
            'recorded_at' => Timing::instant($this->created_at)->toIso8601String(),
        ];
    }
}
