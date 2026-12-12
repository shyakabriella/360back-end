<?php

namespace App\Modules\Settings\Requests;

use App\Modules\Settings\Services\SettingsPermissionService;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateHotelSettingsRequest extends FormRequest
{
    public function authorize(): Response
    {
        $permission = app(SettingsPermissionService::class)
            ->permission(
                $this->route('category'),
                'update'
            );

        return Gate::inspect(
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
