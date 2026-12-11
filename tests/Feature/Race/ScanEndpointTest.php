<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class ScanEndpointTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_full_sequential_run_over_http_finishes_and_ranks_the_runner(): void
    {
        $competition = $this->competition(checkpoints: 2);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);

        $first = $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])
            ->assertCreated()->assertJson(['points_awarded' => 10, 'finished' => false]);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 2)->qr_token])
            ->assertCreated()->assertJson(['finished' => true]);

        $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/ranking")
            ->assertOk()
            ->assertJsonPath('ranking.0.score', 20)
            ->assertJsonPath('ranking.0.checkpoints', 2)
            ->assertJsonPath('ranking.0.finished', true);
    }

    public function test_out_of_order_scan_returns_a_coded_error(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 2)->qr_token])
            ->assertUnprocessable()
            ->assertJson(['code' => 'previous_checkpoints_missing']);
    }

    public function test_scan_from_another_device_or_without_cookie_is_refused(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);

        // The first scan locks the run to this phone (until then another phone could still take it over).
        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])->assertCreated();
        $token = $this->checkpoint($competition, 2)->qr_token;

        $this->defaultCookies = [];
        $this->actingAs($user)->postJson('/en/scans', ['token' => $token])
            ->assertUnprocessable()->assertJson(['code' => 'device_missing']);
        $this->actingAs($user)->withCookie('device', 'some-other-phone')->withCredentials()
            ->postJson('/en/scans', ['token' => $token])
            ->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
    }

    public function test_token_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/en/scans', [])->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson('/en/scans', ['token' => 'short'])->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson('/en/scans', ['token' => str_repeat('a', 40)])->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson('/en/scans', ['token' => ['x']])->assertJsonValidationErrors('token');
    }

    public function test_guests_cannot_scan(): void
    {
        $this->postJson('/en/scans', ['token' => str_repeat('a', 40)])->assertUnauthorized();
    }

    public function test_preview_shows_names_to_registered_runners_only(): void
    {
        $competition = $this->competition(['name' => 'Spring cup']);
        $user = $this->registered($competition);
        $token = $this->checkpoint($competition, 1)->qr_token;

        $this->actingAs($user)->getJson("/en/scans/{$token}")
            ->assertOk()->assertExactJson(['competition' => 'Spring cup', 'checkpoint' => 'CP1', 'geofence_meters' => null]);
        $this->actingAs(User::factory()->create())->getJson("/en/scans/{$token}")->assertForbidden();
        $this->actingAs($user)->getJson('/en/scans/'.str_repeat('z', 40))->assertUnprocessable();
    }

    public function test_scans_are_rate_limited(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 30) as $_) {
            $this->actingAs($user)->postJson('/en/scans', ['token' => str_repeat('a', 40)]);
        }

        $this->actingAs($user)->postJson('/en/scans', ['token' => str_repeat('a', 40)])->assertStatus(429);
    }
}
