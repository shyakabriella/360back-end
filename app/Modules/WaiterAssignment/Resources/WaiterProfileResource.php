<?php

namespace App\Modules\WaiterAssignment\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WaiterProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,

            'employee_name' => $this->whenLoaded(
                'user',
                fn () => $this->user?->name
            ),

            'status' => $this->status,

            'availability_status' => $this->availability_status,

            'maximum_tables' => $this->maximum_tables,

            'automatic_assignment_enabled' => $this->automatic_assignment_enabled,

            'assigned_tables' => $this->whenCounted('tableAssignments'),

            'assigned_sessions' => $this->whenCounted('sessionAssignments'),

            'availability_changed_at' => $this->availability_changed_at,

            'last_assigned_at' => $this->last_assigned_at,
        ];
    }
}
