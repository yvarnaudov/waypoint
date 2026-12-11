<?php

namespace Tests\Feature\Race;

use App\Events\CompetitorsChanged;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_user_registers_for_an_open_competition_and_it_is_idempotent(): void
    {
        $competition = $this->competition(status: 'active');
        $user = User::factory()->create();

        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/register")->assertOk()->assertJson(['registered' => true]);
        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/register")->assertOk();

        $this->assertSame(1, $competition->competitors()->count());
    }

    public function test_registering_announces_the_new_runner_once(): void
    {
        $competition = $this->competition(status: 'active');
        $user = User::factory()->create();
        Event::fake([CompetitorsChanged::class]);

        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/register")->assertOk();
        $this->actingAs($user)->postJson("/en/competitions/{$competition->id}/register")->assertOk();

        Event::assertDispatchedTimes(CompetitorsChanged::class, 1);
        Event::assertDispatched(CompetitorsChanged::class, fn ($e) => $e->competitionId === $competition->id);
    }

    public function test_runners_see_who_else_is_registered_by_name_only(): void
    {
        $competition = $this->competition(status: 'active');
        $other = $this->registered($competition, User::factory()->create(['name' => 'Bea', 'email' => 'bea@example.com']));
        $me = $this->registered($competition, User::factory()->create(['name' => 'Al']));

        $this->actingAs($me)->get("/en/competitions/{$competition->id}")->assertInertia(fn (Assert $p) => $p
            ->component('competitions/Show')
            ->has('competitors', 2)
            ->where('competitors.0', ['id' => $me->id, 'name' => 'Al'])
            ->where('competitors.1', ['id' => $other->id, 'name' => 'Bea']));
    }

    public function test_page_requests_are_redirected_back(): void
    {
        $competition = $this->competition(status: 'active');

        $this->actingAs(User::factory()->create())->from('/en/x')->post("/en/competitions/{$competition->id}/register")->assertRedirect('/en/x');
    }

    public function test_registration_is_refused_unless_the_competition_is_open(): void
    {
        foreach (['started', 'finished'] as $status) {
            $competition = $this->competition(status: $status);

            $this->actingAs(User::factory()->create())->postJson("/en/competitions/{$competition->id}/register")
                ->assertUnprocessable()
                ->assertJson(['code' => 'registration_closed']);
            $this->assertSame(0, $competition->competitors()->count());
        }
    }

    public function test_registration_is_refused_after_the_closing_time(): void
    {
        $competition = $this->competition(['registration_closes_at' => now()->subMinute()], status: 'active');

        $this->actingAs(User::factory()->create())->postJson("/en/competitions/{$competition->id}/register")
            ->assertUnprocessable()->assertJson(['code' => 'registration_closed']);
    }

    public function test_draft_competitions_cannot_be_registered_for_by_competitors(): void
    {
        $competition = $this->competition(status: 'inactive');

        $this->actingAs(User::factory()->create())->postJson("/en/competitions/{$competition->id}/register")->assertNotFound();
    }

    public function test_guests_cannot_register(): void
    {
        $competition = $this->competition(status: 'active');

        $this->postJson("/en/competitions/{$competition->id}/register")->assertUnauthorized();
    }
}
