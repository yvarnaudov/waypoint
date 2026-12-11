<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class StartRunTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_runner_starts_and_receives_a_device_cookie_bound_to_the_run(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);

        $response = $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/start")->assertCreated();

        $run = $competition->runs()->firstOrFail();
        $cookie = $response->getCookie('device', decrypt: false);
        $this->assertTrue($cookie->isHttpOnly());
        // The cookie is encrypted for the browser; the server reads back the same token.
        $this->assertNotSame($run->device_token, $cookie->getValue());
        $this->assertSame($run->device_token, CookieValuePrefix::remove(decrypt($cookie->getValue(), false)));
        $this->assertTrue($run->started_at->isToday());
    }

    public function test_starting_twice_is_refused(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $this->startRun($user, $competition);

        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/start")
            ->assertUnprocessable()->assertJson(['code' => 'already_started']);
        $this->assertSame(1, $competition->runs()->count());
    }

    public function test_must_be_registered_and_competition_started(): void
    {
        $competition = $this->competition();
        $open = $this->competition(status: 'active');

        $this->actingAs(User::factory()->create())->postJson("/en/competitions/{$competition->id}/start")
            ->assertUnprocessable()->assertJson(['code' => 'not_registered']);

        $user = $this->registered($open);
        $this->actingAs($user)->postJson("/en/competitions/{$open->id}/start")
            ->assertUnprocessable()->assertJson(['code' => 'competition_not_started']);
    }

    public function test_a_phone_keeps_its_device_token_across_competitions(): void
    {
        $first = $this->competition();
        $second = $this->competition();
        $user = $this->registered($first);
        $this->registered($second, $user);

        $cookie = $this->startRun($user, $first);
        $this->actingAs($user)->withCookie('device', $cookie)->withCredentials()->postJson("/en/competitions/{$second->id}/start")->assertCreated();

        $this->assertSame($first->runs()->first()->device_token, $second->runs()->first()->device_token);
    }

    public function test_mass_start_uses_the_shared_competition_clock(): void
    {
        $startedAt = now()->subMinutes(7)->startOfSecond();
        $competition = $this->competition(['start_mode' => 'mass', 'started_at' => $startedAt]);
        $user = $this->registered($competition);

        $this->startRun($user, $competition);

        $this->assertTrue($competition->runs()->first()->started_at->equalTo($startedAt));
    }
}
