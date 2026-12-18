<?php

namespace App\Modules\ApartmentMaintenance\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransitionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => 'required|in:pending,assigned,in_progress,on_hold,completed,cancelled',
            'staff_id' => 'nullable|ulid|prohibited_unless:status,assigned',
            'note' => 'nullable|string|max:5000|required_if:status,cancelled,pending',
            'confirmed' => 'accepted_if:status,completed',
        ];
    }
}
