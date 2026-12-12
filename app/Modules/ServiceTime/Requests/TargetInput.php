<?php

namespace App\Modules\ServiceTime\Requests;

use App\Modules\ServiceTime\Services\OperationalSources;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TargetInput extends FormRequest
{
    public function rules(): array
    {
        return [
            'measurement_type' => [
                'required', Rule::in(OperationalSources::TYPES),
                'not_in:request_response,request_escalation,waiter_request_coverage,waiter_session_coverage,payment_request_to_session_close',
            ],
            'category' => ['sometimes', 'string', 'max:40', 'regex:/^[a-z_]+$|^\*$/'],
            'duration_seconds' => ['required', 'integer', 'between:1,604800'],
            'active' => ['sometimes', 'boolean'],
            'effective_at' => ['sometimes', 'date', 'after_or_equal:now'],
            'outlet' => ['sometimes', 'ulid', 'prohibits:department'],
            'station' => ['sometimes', 'ulid'],
            'department' => ['sometimes', 'ulid', 'prohibits:station'],
        ];
    }
}
