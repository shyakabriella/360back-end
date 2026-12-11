<?php

namespace App\Modules\Bar\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BarStaffAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'employee' => $this->whenLoaded('user', fn () => $this->user->name),
            ...$this->only(['assignment_role', 'status', 'assigned_at', 'ended_at']),
        ];
    }
}
