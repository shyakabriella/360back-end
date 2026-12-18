<?php

namespace App\Modules\ApartmentMaintenance\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TicketRequest extends FormRequest
{
    public function rules(): array
    {
        $scheduled = $this->boolean('blocks_unit') || $this->filled('recurrence') || $this->filled('start_date') || $this->filled('end_date');
        $cost = ['nullable', 'numeric', 'min:0', $this->input('currency') === 'RWF' ? 'regex:/^\d{1,10}$/D' : 'regex:/^\d{1,10}(\.\d{1,2})?$/D'];

        return [
            'title' => 'required|string|max:150', 'description' => 'nullable|string|max:5000', 'category' => 'required|string|max:80',
            'type' => 'required|in:preventive,corrective', 'priority' => 'required|in:low,normal,high,emergency',
            'unit_id' => ['nullable', 'ulid', 'prohibits:common_area', Rule::requiredIf($this->boolean('blocks_unit'))],
            'common_area' => 'nullable|required_without:unit_id|string|max:120',
            'blocks_unit' => 'required|boolean',
            'start_date' => [Rule::requiredIf($scheduled), 'nullable', 'date_format:Y-m-d'],
            'end_date' => [Rule::requiredIf($scheduled), 'nullable', 'date_format:Y-m-d', 'after:start_date'],
            'recurrence' => ['nullable', 'in:daily,weekly,monthly,quarterly,yearly', 'prohibited_unless:type,preventive', Rule::prohibitedIf(! $this->isMethod('POST'))],
            'occurrences' => 'nullable|required_with:recurrence|integer|min:2|max:52',
            'contractor' => 'nullable|string|max:150', 'contact' => 'nullable|string|max:180',
            'currency' => 'required|in:RWF,USD', 'estimated' => $cost, 'materials' => $cost, 'labour' => $cost, 'other_cost' => $cost,
            'status' => 'prohibited', 'reference' => 'prohibited', 'availability_block_id' => 'prohibited', 'hotel_id' => 'prohibited', 'staff_id' => 'prohibited',
        ];
    }
}
