<?php

namespace App\Modules\Settings\Contracts;

use App\Models\Hotel;
use App\Models\User;

interface HotelSettingsRepository
{
    public function getOverrides(
        Hotel $hotel
    ): array;

    public function updateCategory(
        Hotel $hotel,
        string $category,
        array $settings,
        User $actor
    ): array;

    public function resetCategory(
        Hotel $hotel,
        string $category,
        User $actor
    ): void;
}
