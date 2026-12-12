<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Hotel> */
class HotelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->company(),
            'code' => fake()->unique()->bothify('HT-####-??'),
            'business_type' => 'hotel',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (Hotel $hotel) => $hotel->settings()->create());
    }
}
