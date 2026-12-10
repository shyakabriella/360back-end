<?php

namespace App\Modules\Settings\Requests;

use App\Modules\Settings\Services\SettingsPermissionService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHotelSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = app(SettingsPermissionService::class)
            ->permission(
                $this->route('category'),
                'update'
            );

        return $this->user()->can(
            $permission,
            $this->route('hotel')
        );
    }

    public function rules(): array
    {
        return [
            'settings' => [
                'required',
                'array',
                'min:1',
                'max:50',
            ],
        ];
    }
}
