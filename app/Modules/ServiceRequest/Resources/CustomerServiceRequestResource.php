<?php

namespace App\Modules\ServiceRequest\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerServiceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,

            'request_type' => $this->request_type,

            'status' => $this->status,

            'customer_note' => $this->customer_note,

            'requested_at' => $this->requested_at,

            'acknowledged_at' => $this->acknowledged_at,

            'started_at' => $this->started_at,

            'completed_at' => $this->completed_at,

            'cancelled_at' => $this->cancelled_at,

            'rejected_at' => $this->rejected_at,

            'response_due_at' => $this->response_due_at,

            'response_time_seconds' => $this->responseTimeSeconds(),

            'can_withdraw' => $this->status === 'pending',
        ];
    }
}
