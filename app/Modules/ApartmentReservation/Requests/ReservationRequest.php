<?php

namespace App\Modules\ApartmentReservation\Requests;

use App\Models\ApartmentReservation;

class ReservationRequest extends InventoryRequest
{
    public function rules(): array
    {
        return ['editing' => 'prohibited', 'submission_id' => $this->isMethod('POST') ? 'required|uuid' : 'prohibited',
            'guest_id' => 'nullable|ulid', 'guest_name' => 'required_without:guest_id|nullable|string|max:160', 'email' => 'nullable|email|max:200', 'telephone' => 'nullable|string|max:50', 'nationality' => 'nullable|string|max:100', 'address' => 'nullable|string|max:500',
            'adults' => 'required|integer|min:1|max:500', 'children' => 'required|integer|min:0|max:500',
            'unit_ids' => 'required|array|min:1|max:20', 'unit_ids.*' => 'required|ulid|distinct:ignore_case',
            'source' => 'required|in:'.ApartmentReservation::SOURCES, 'special_requests' => 'nullable|string|max:4000', 'internal_notes' => 'nullable|string|max:5000',
            'override_minor' => 'nullable|integer|min:1|max:99999999999999', 'override_reason' => 'nullable|required_with:override_minor|string|max:1000',
            'expected_minor' => 'nullable|integer|min:1', 'status' => 'prohibited', 'total_minor' => 'prohibited', 'payment_status' => 'prohibited', 'hotel_id' => 'prohibited'] + parent::rules();
    }
}
