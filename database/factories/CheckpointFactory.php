<?php

namespace Database\Factories;

use App\Models\Checkpoint;
use App\Models\Competition;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Checkpoint>
 */
class CheckpointFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'lat' => fake()->latitude(41, 44),
            'lon' => fake()->longitude(22, 28),
            'order' => 1,
            'points' => 10,
            'qr_token' => Str::random(40),
        ];
    }
}
