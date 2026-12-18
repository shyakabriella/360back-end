<?php

namespace App\Modules\ApartmentCategory\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->isMethod('post') && ! $this->has('slug') && is_string($this->name)) {
            $this->merge(['slug' => Str::slug(preg_replace('/ apartment$/i', '', $this->name))]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';
        $rules = [
            'name' => [$required, 'required', 'string', 'max:255'],
            'slug' => [$required, 'required', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'not_in:featured', Rule::unique('apartment_categories')->where('hotel_id', $this->route('hotel')->id)->ignore($this->route('category')?->id)],
            'description' => 'nullable|string|max:15000', 'short_description' => 'nullable|string|max:500', 'seo_description' => 'nullable|string|max:500',
            'size_sqm' => 'nullable|numeric|decimal:0,2|min:0.01|max:9999999.99',
            'is_published' => 'missing', 'category_code' => 'missing', 'organization_id' => 'missing', 'hotel_id' => 'missing', 'display_order' => 'missing', 'is_featured' => 'missing', 'is_active' => 'missing',
        ];
        foreach (['floor_description', 'bed_configuration', 'seo_title'] as $key) {
            $rules[$key] = 'nullable|string|max:255';
        }
        foreach (['bedrooms', 'max_guests', 'max_adults', 'max_children', 'bathrooms', 'living_rooms', 'kitchens', 'balconies'] as $key) {
            $min = in_array($key, ['bedrooms', 'max_guests'], true) ? 1 : 0;
            $rules[$key] = "nullable|integer|min:$min|max:65535";
        }

        return $rules;
    }
}
