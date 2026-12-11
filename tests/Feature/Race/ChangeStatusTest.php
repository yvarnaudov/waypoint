<?php

namespace Tests\Feature\Race;

use App\Enums\CompetitionStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class ChangeStatusTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private function organizer(): User
    {
        return User::factory()->organizer()->create();
    }

    private function change($user, $competition, $status)
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->putJson("/en/competitions/{$competition->id}/status", ['status' => $status]);
    }

    public function test_organizer_walks_the_whole_lifecycle(): void
    {
        $competition = $this->competition(status: 'inactive');
        $organizer = $this->organizer();

        $this->change($organizer, $competition, 'active')->assertOk()->assertJson(['status' => 'active']);
        $this->change($organizer, $competition, 'started')->assertOk();
        $this->assertNotNull($competition->fresh()->started_at);

        $runner = $this->registered($competition);
        $this->startRun($runner, $competition);

        $this->change($organizer, $competition, 'finished')->assertOk();
        $this->assertNotNull($runner->runs()->first()->finished_at);
        $this->assertSame(CompetitionStatus::Finished, $competition->fresh()->status);
    }

    public function test_invalid_transitions_are_refused(): void
    {
        $organizer = $this->organizer();

        $this->change($organizer, $this->competition(status: 'inactive'), 'started')->assertUnprocessable()->assertJson(['code' => 'invalid_status_change']);
        $this->change($organizer, $this->competition(status: 'finished'), 'active')->assertUnprocessable()->assertJson(['code' => 'invalid_status_change']);
        $this->change($organizer, $this->competition(), 'inactive')->assertUnprocessable();
    }

    public function test_cannot_start_without_checkpoints(): void
    {
        $this->change($this->organizer(), $this->competition(checkpoints: 0, status: 'active'), 'started')
            ->assertUnprocessable()->assertJson(['code' => 'no_checkpoints']);
    }

    public function test_status_value_is_validated(): void
    {
        $competition = $this->competition(status: 'inactive');

        $this->change($this->organizer(), $competition, 'bogus')->assertJsonValidationErrors('status');
        $this->change($this->organizer(), $competition, null)->assertJsonValidationErrors('status');
    }

    public function test_competitors_cannot_change_status(): void
    {
        $competition = $this->competition(status: 'inactive');

        $this->change(User::factory()->create(), $competition, 'active')->assertForbidden();
        $this->assertSame(CompetitionStatus::Inactive, $competition->fresh()->status);
    }

    public function test_organizers_must_confirm_their_password_first(): void
    {
        $competition = $this->competition(status: 'inactive');

        $this->actingAs($this->organizer())->putJson("/en/competitions/{$competition->id}/status", ['status' => 'active'])->assertStatus(423);
        $this->assertSame(CompetitionStatus::Inactive, $competition->fresh()->status);
    }

    public function test_a_start_can_be_undone_while_nobody_has_started(): void
    {
        $competition = $this->competition(['start_mode' => 'mass']);
        $this->registered($competition); // registered, but has not pressed start
        $organizer = $this->organizer();

        $this->change($organizer, $competition, 'active')->assertOk()->assertJson(['status' => 'active']);

        $this->assertSame(CompetitionStatus::Active, $competition->fresh()->status);
        $this->assertNull($competition->fresh()->started_at); // the mistaken mass-start time is gone

        // Started again later: a fresh start time.
        $this->travel(10)->minutes();
        $this->change($organizer, $competition, 'started')->assertOk();
        $this->assertEqualsWithDelta(now()->timestamp, $competition->fresh()->started_at->timestamp, 2);
    }

    public function test_a_start_cannot_be_undone_once_a_runner_has_started(): void
    {
        $competition = $this->competition();
        $this->startRun($this->registered($competition), $competition);

        $this->change($this->organizer(), $competition, 'active')
            ->assertUnprocessable()->assertJson(['code' => 'race_underway']);

        $this->assertSame(CompetitionStatus::Started, $competition->fresh()->status);
    }

    public function test_organizers_are_only_offered_the_undo_while_it_is_possible(): void
    {
        $competition = $this->competition();
        $organizer = $this->organizer();
        $page = fn () => $this->actingAs($organizer)->get("/en/competitions/{$competition->id}")->viewData('page')['props']['statusTransitions'];

        $this->assertSame(['finished', 'active'], $page());

        $this->startRun($this->registered($competition), $competition);
        $this->assertSame(['finished'], $page());

        // Runners are never sent the transitions.
        $this->assertSame([], $this->actingAs($this->registered($competition))->get("/en/competitions/{$competition->id}")->viewData('page')['props']['statusTransitions']);
    }

    public function test_a_runner_cannot_start_once_the_start_was_undone(): void
    {
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $this->change($this->organizer(), $competition, 'active')->assertOk();

        $this->actingAs($runner)->postJson("/en/competitions/{$competition->id}/start")
            ->assertUnprocessable()->assertJson(['code' => 'competition_not_started']);
    }
}
