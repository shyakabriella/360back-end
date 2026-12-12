<?php

namespace App\Http\Requests\HotelManagement;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'required', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'suspended', 'inactive'])],
            'organization' => ['sometimes', 'required', 'ulid', 'prohibits:hotel'],
            'hotel' => ['sometimes', 'required', 'ulid', 'prohibits:organization'],
            'business_type' => ['sometimes', 'required', Rule::in(['hotel', 'restaurant', 'bar', 'resort'])],
            'type' => ['sometimes', 'required', Rule::in(['independent', 'group'])],
            'scope' => ['sometimes', 'required', Rule::in(['platform', 'organization', 'hotel'])],
        ];
    }

    public function filter(Builder $query, array $columns, string $searchColumn = 'name'): Builder
    {
        foreach ($this->safe()->only($columns) as $column => $value) {
            $query->where($column, $value);
        }

        if (($search = $this->validated('search')) !== null) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $query->whereRaw("{$searchColumn} LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
        }

        return $query->orderBy('id');
    }
}
