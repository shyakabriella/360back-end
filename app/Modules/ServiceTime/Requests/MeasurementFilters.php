<?php

namespace App\Modules\ServiceTime\Requests;

use App\Modules\ServiceTime\Services\OperationalSources;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MeasurementFilters extends FormRequest
{
    public function rules(): array
    {
        return [
            'period' => ['sometimes', 'in:today,yesterday,this_week,this_month,custom'],
            'from' => ['required_if:period,custom', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'required_if:period,custom', 'date_format:Y-m-d', 'after_or_equal:from'],
            'operating_date' => ['sometimes', 'date_format:Y-m-d', 'prohibits:period,from,to'],
            'due_within_seconds' => ['sometimes', 'integer', 'between:1,86400'],
            'category' => ['sometimes', 'string', 'max:40'],
            'source' => ['sometimes', Rule::in([...array_keys(OperationalSources::HISTORIES), 'order'])],
            'measurement_type' => ['sometimes', Rule::in(OperationalSources::TYPES)],
            'status' => ['sometimes', 'in:running,completed,cancelled,rejected,invalid'],
            'breached' => ['sometimes', 'boolean'],
            'target_version' => ['sometimes', 'ulid'],
            'department' => ['sometimes', 'ulid'],
            'station' => ['sometimes', 'ulid'],
            'employee' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
