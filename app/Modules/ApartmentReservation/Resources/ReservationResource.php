<?php

namespace App\Modules\ApartmentReservation\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['public_id', 'reference', 'source', 'start_date', 'end_date', 'adults', 'children', 'period', 'currency', 'total_minor', 'calculated_minor', 'hold_until', 'confirmed_at', 'created_at', 'payment_status']) + [
            'status' => $this->resource->expired() ? 'cancelled' : $this->status,
            'guest_name' => $this->guest_snapshot['guest_name'],
            'units' => $this->rooms->map(function ($room) {
                $original = $room->quote['unit'];
                if (! in_array($this->status, ['checked_in', 'checked_out']) || ! $room->stay) {
                    return $original;
                }
                $stay = $room->stay;

                return array_replace($original, ['public_id' => $room->unit->public_id, 'unit_number' => $room->unit->unit_number, 'stay_status' => $stay->departed_at ? 'checked_out' : 'checked_in', 'stay_start' => $stay->start_date, 'stay_end' => $stay->end_date]);
            })->all(),
        ];
    }

    public function details(): array
    {
        return $this->resolve() + ['guest_id' => $this->guest->public_id, 'guest' => $this->guest_snapshot, 'special_requests' => $this->special_requests, 'internal_notes' => $this->internal_notes, 'override_reason' => $this->override_reason, 'quotes' => $this->rooms->pluck('quote')->all()];
    }
}
