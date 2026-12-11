<?php

namespace Tests\Feature\Administration;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class GeofenceSettingTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private function as(): static
    {
        return $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    private function payload(array $o = []): array
    {
        return [
            'name' => 'Cup', 'date' => '2026-12-01T10:00:00+02:00', 'type' => 'sequential', 'start_mode' => 'per_runner',
            'location_visibility' => 'with_clue', 'location_penalty_percent' => 50, ...$o,
        ];
    }

    public function test_a_geofence_can_be_set_and_cleared(): void
    {
        $this->as()->postJson('/en/administration/competitions', $this->payload(['geofence_meters' => 50]))->assertRedirect();
        $competition = \App\Models\Competition::firstOrFail();
        $this->assertSame(50, $competition->geofence_meters);

        $this->as()->putJson("/en/administration/competitions/{$competition->id}", $this->payload(['geofence_meters' => null]))->assertRedirect();
        $this->assertNull($competition->fresh()->geofence_meters);
    }

    public function test_it_is_off_by_default(): void
    {
        $this->as()->postJson('/en/administration/competitions', $this->payload())->assertRedirect();

        $this->assertNull(\App\Models\Competition::firstOrFail()->geofence_meters);
    }

    public function test_the_radius_must_be_realistic_for_phone_gps(): void
    {
        $post = fn ($v) => $this->as()->postJson('/en/administration/competitions', $this->payload(['geofence_meters' => $v]));

        $post(5)->assertJsonValidationErrors('geofence_meters');   // tighter than GPS can honestly deliver
        $post(0)->assertJsonValidationErrors('geofence_meters');
        $post(1001)->assertJsonValidationErrors('geofence_meters');
        $post('far')->assertJsonValidationErrors('geofence_meters');
        $post(10)->assertRedirect();
    }

    public function test_it_cannot_be_changed_once_the_race_has_started(): void
    {
        $competition = $this->competition(['geofence_meters' => 50]);
        $course = $competition->checkpoints()->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'lat' => $c->lat, 'lon' => $c->lon, 'points' => $c->points])->all();

        $this->as()->putJson("/en/administration/competitions/{$competition->id}", $this->payload(['geofence_meters' => null, 'checkpoints' => $course]))
            ->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $this->as()->putJson("/en/administration/competitions/{$competition->id}", $this->payload(['geofence_meters' => 50, 'checkpoints' => $course]))
            ->assertRedirect();

        $this->assertSame(50, $competition->fresh()->geofence_meters);
    }
}
