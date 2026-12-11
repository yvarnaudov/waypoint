<?php

namespace Database\Factories;

use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Run>
 */
class RunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory()->started(),
            'user_id' => User::factory(),
            'started_at' => now(),
            'device_token' => (string) Str::uuid(),
        ];
    }
}
