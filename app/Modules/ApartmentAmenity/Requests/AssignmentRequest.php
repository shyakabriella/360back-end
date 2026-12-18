<?php

namespace App\Modules\ApartmentAmenity\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssignmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scope' => 'required|in:property,category,unit', 'mode' => 'required|in:include,exclude,inherit',
            'targets' => 'required_unless:scope,property|prohibited_if:scope,property|array|min:1|max:500',
            'targets.*' => 'required|ulid|distinct:ignore_case',
            'confirmed' => 'required|accepted'];
    }
}
