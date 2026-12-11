<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class RunnerPageTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_runner_page_is_empty_without_a_live_registration(): void
    {
        $this->competition(); // live, but this user is not in it
        $this->registered($this->competition(status: 'active'), $user = User::factory()->create()); // registered, not live

        $this->actingAs($user)->get('/en/run')->assertInertia(fn (Assert $p) => $p
            ->component('run/Index')
            ->where('competition', null)
            ->where('run', null));
    }

    public function test_runner_page_shows_the_live_race_before_and_after_starting(): void
    {
        $competition = $this->competition(['name' => 'Autumn cup']);
        $user = $this->registered($competition);

        $this->actingAs($user)->get('/en/run')->assertInertia(fn (Assert $p) => $p
            ->where('competition.id', $competition->id)
            ->where('competition.name', 'Autumn cup')
            ->where('competition.checkpoints_count', 3)
            ->where('run', null));

        $this->startRun($user, $competition);

        $this->actingAs($user)->get('/en/run')->assertInertia(fn (Assert $p) => $p
            ->has('run.started_at')
            ->where('run.finished_at', null));
    }

    public function test_runner_page_lists_every_live_race_and_lets_the_runner_pick_one(): void
    {
        $first = $this->competition(['name' => 'Morning', 'started_at' => now()->subHours(2)]);
        $second = $this->competition(['name' => 'Evening', 'started_at' => now()->subHour()]);
        $user = $this->registered($first);
        $this->registered($second, $user);

        $this->actingAs($user)->get('/en/run')->assertInertia(fn (Assert $p) => $p
            ->has('live', 2)
            ->where('live.0.id', $first->id)
            ->where('competition.id', $first->id));

        $this->actingAs($user)->get("/en/run?competition={$second->id}")->assertInertia(fn (Assert $p) => $p
            ->where('competition.id', $second->id));

        // A race the user is not in is ignored, not leaked.
        $other = $this->competition();
        $this->actingAs($user)->get("/en/run?competition={$other->id}")->assertInertia(fn (Assert $p) => $p
            ->where('competition.id', $first->id));
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/en/run')->assertRedirect('/en/login');
    }

    public function test_progress_includes_server_time_for_the_live_timer(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $this->startRun($user, $competition);

        $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->assertJsonStructure(['server_time']);
    }

    public function test_scan_landing_page_opens_from_a_native_camera_url(): void
    {
        $competition = $this->competition();
        $token = $this->checkpoint($competition, 1)->qr_token;

        $this->actingAs($this->registered($competition))->get("/en/scan/{$token}")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('scan/Confirm')->where('token', $token));
    }

    public function test_scan_landing_requires_login_and_hides_unknown_tokens(): void
    {
        $token = $this->checkpoint($this->competition(), 1)->qr_token;

        $this->get("/en/scan/{$token}")->assertRedirect('/en/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/en/scan/'.str_repeat('z', 40))->assertNotFound();
        $this->actingAs($user)->get('/en/scan/too-short')->assertNotFound();
        $this->actingAs($user)->get('/en/scan/'.str_repeat('!', 40))->assertNotFound();
    }
}
