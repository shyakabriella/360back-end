<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantManagement;
use App\Http\Requests\HotelManagement\SettingsRequest;
use App\Http\Resources\HotelManagement\HotelSettingResource;
use App\Models\Hotel;
use Illuminate\Support\Facades\Gate;

class HotelSettingController
{
    public function show(Hotel $hotel): HotelSettingResource
    {
        Gate::authorize('manage', [$hotel, 'hotels.settings.view']);

        return new HotelSettingResource($hotel->settings()->firstOrFail());
    }

    public function update(SettingsRequest $request, Hotel $hotel, TenantManagement $management): HotelSettingResource
    {
        return new HotelSettingResource($management->updateSettings($request->user(), $hotel, $request->validated()));
    }
}
