<?php

namespace Database\Factories;

use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\LocationVisibility;
use App\Models\Competition;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Competition>
 */
class CompetitionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => fn () => Organization::default()->getKey(),
            'name' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'date' => now()->addDays(fake()->numberBetween(1, 60)),
            'status' => CompetitionStatus::Active,
            'type' => CompetitionType::Sequential,
            // Tests read the coordinates a runner sees; the app's own default for a new race is `never`.
            'location_visibility' => LocationVisibility::WithClue,
        ];
    }

    public function status(CompetitionStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function started(): static
    {
        return $this->state(fn () => ['status' => CompetitionStatus::Started, 'started_at' => now()]);
    }

    public function freeOrder(): static
    {
        return $this->state(fn () => ['type' => CompetitionType::FreeOrder]);
    }
}
