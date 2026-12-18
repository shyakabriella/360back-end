<?php

namespace App\Modules\ApartmentFrontDesk\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $room = $this->room;
        $b = $room->reservation;

        return [
            'public_id' => $this->public_id, 'reference' => $b->reference, 'booking_id' => $b->public_id,
            'guest_name' => $b->guest_snapshot['guest_name'], 'unit_id' => $room->unit->public_id, 'unit_number' => $room->unit->unit_number,
            'arrived_at' => $this->arrived_at->toISOString(), 'expected_at' => $this->expected_at->toISOString(), 'departed_at' => $this->departed_at?->toISOString(),
            'overdue' => ! $this->departed_at && $this->expected_at->isPast(), 'end_date' => $this->end_date,
            'currency' => $b->currency, 'room_minor' => $room->quote['total'], 'reservation_minor' => $b->total_minor,
            'extension_minor' => array_sum(array_column($this->extensions, 'total')), 'additional_minor' => array_sum(array_column($this->charges, 'amount')),
            'companions' => $this->companions, 'registration' => $this->registration, 'inspection' => $this->inspection, 'charges' => $this->charges, 'extensions' => $this->extensions,
            'guest' => $b->guest_snapshot, 'special_requests' => $b->special_requests, 'internal_notes' => $b->internal_notes, 'has_document' => $this->document !== null,
        ];
    }
}
