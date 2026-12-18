<?php

namespace App\Modules\ApartmentPricing\Requests;

use App\Models\ApartmentRate;
use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'unit_public_id' => 'required|ulid', 'currency' => 'required|in:RWF,USD', 'period' => 'required|in:'.ApartmentRate::PERIODS,
            'start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after:start_date'];
    }
}
