<?php

namespace App\Modules\ApartmentReservation\Requests;

use App\Models\ApartmentRate;
use Illuminate\Foundation\Http\FormRequest;

class InventoryRequest extends FormRequest
{
    public function rules(): array
    {
        return ['start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after:start_date', 'currency' => 'required|in:RWF,USD', 'period' => 'required|in:'.ApartmentRate::PERIODS, 'editing' => 'nullable|ulid'];
    }
}
