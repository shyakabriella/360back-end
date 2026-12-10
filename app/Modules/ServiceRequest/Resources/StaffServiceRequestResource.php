<?php

namespace App\Modules\ServiceRequest\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffServiceRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,

            'request_type' => $this->request_type,

            'status' => $this->status,

            'priority' => $this->priority,

            'customer_note' => $this->customer_note,

            'staff_note' => $this->staff_note,

            'requested_at' => $this->requested_at,

            'acknowledged_at' => $this->acknowledged_at,

            'started_at' => $this->started_at,

            'completed_at' => $this->completed_at,

            'cancelled_at' => $this->cancelled_at,

            'rejected_at' => $this->rejected_at,

            'escalated_at' => $this->escalated_at,

            'response_due_at' => $this->response_due_at,

            'response_time_seconds' => $this->responseTimeSeconds(),

            'is_overdue' => $this->isOverdue(),

            'closure_reason' => $this->closure_reason,

            'session' => $this->whenLoaded(
                'customerSession',
                function () {
                    $session = $this->customerSession;

                    return [
                        'public_id' => $session->public_id,

                        'status' => $session->status,

                        'table' => $session->outletTable
                            ? [
                                'public_id' => $session->outletTable->public_id,

                                'name' => $session->outletTable->name,

                                'code' => $session->outletTable->code,
                            ]
                            : null,
                    ];
                }
            ),

            'participant' => $this->whenLoaded(
                'participant',
                fn () => [
                    'public_id' => $this->participant->public_id,
                    'display_name' => $this->participant->display_name,
                ]
            ),

            'acknowledged_by' => $this->whenLoaded(
                'acknowledgedBy',
                fn () => $this->acknowledgedBy?->name
            ),
        ];
    }
}
