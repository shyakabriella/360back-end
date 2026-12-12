<?php

namespace App\Modules\CustomerSession\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'status' => $this->status,
            'guest_count' => $this->guest_count,
            'table' => $this->whenLoaded(
                'outletTable',
                fn () => [
                    'public_id' => $this->outletTable?->public_id,
                    'name' => $this->outletTable?->name,
                    'code' => $this->outletTable?->code,
                ]
            ),
            'requested_at' => $this->requested_at,
            'request_expires_at' => $this->request_expires_at,
            'started_at' => $this->started_at,
            'payment_requested_at' => $this->payment_requested_at,
            'closed_at' => $this->closed_at,
        ];
    }
}
