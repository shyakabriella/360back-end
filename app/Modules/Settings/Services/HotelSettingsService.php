<?php

namespace App\Modules\Settings\Services;

use App\Models\Hotel;
use App\Models\User;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HotelSettingsService
{
    public function __construct(
        private SettingsRegistry $registry,
        private HotelSettingsRepository $repository
    ) {}

    public function all(Hotel $hotel): array
    {
        return $this->registry->resolve(
            $this->repository->getOverrides($hotel)
        );
    }

    public function category(
        Hotel $hotel,
        string $category
    ): array {
        $this->registry->category($category);

        return $this->all($hotel)[$category];
    }

    public function get(
        Hotel $hotel,
        string $key
    ): mixed {
        return $this->registry->get(
            $key,
            $this->repository->getOverrides($hotel)
        );
    }

    public function update(
        Hotel $hotel,
        string $category,
        array $settings,
        User $actor
    ): array {
        $validated = $this->registry->validate(
            $category,
            $settings
        );

        if ($validated === []) {
            throw ValidationException::withMessages([
                'settings' => 'At least one setting is required.',
            ]);
        }

        return DB::transaction(function () use (
            $hotel,
            $category,
            $validated,
            $actor
        ) {
            $hotel = Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $this->repository->updateCategory(
                $hotel,
                $category,
                $validated,
                $actor
            );

            return $this->category(
                $hotel,
                $category
            );
        });
    }

    public function reset(
        Hotel $hotel,
        string $category,
        User $actor
    ): array {
        $this->registry->category($category);

        return DB::transaction(function () use (
            $hotel, $category, $actor
        ) {
            $hotel = Hotel::query()
                ->lockForUpdate()
                ->findOrFail($hotel->id);

            $this->repository->resetCategory(
                $hotel,
                $category,
                $actor
            );

            return $this->category(
                $hotel,
                $category
            );
        });
    }
}
