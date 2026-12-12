<?php

namespace App\Modules\Notification\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

final class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'subject_public_id' => $this->subject_public_id,
            'category' => $this->category,
            'type' => $this->type,
            'priority' => $this->priority,
            'title' => $this->title,
            'delivery_status' => $this->status,
            'message' => $this->message,
            'alerts' => $this->alerts,
            'actionable' => (bool) $this->actionable && $this->resolved_at === null && Carbon::parse($this->expires_at)->isFuture()
                && ! in_array($this->status, ['cancelled', 'expired', 'resolved'], true),
            'read_at' => $this->timestamp($this->read_at),
            'acknowledged_at' => $this->timestamp($this->acknowledged_at),
            'transport_accepted_at' => $this->timestamp($this->accepted_at),
            'resolved_at' => $this->timestamp($this->resolved_at),
            'created_at' => $this->timestamp($this->created_at),
            'expires_at' => $this->timestamp($this->expires_at),
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value)->toISOString();
    }
}
