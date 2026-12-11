<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    /** Runs the whole course `$minutes` after starting, in a race that is already over. */
    private function raced(User $user, string $name, int $minutes, int $daysAgo, array $competition = []): Run
    {
        $race = $this->competition(['name' => $name, 'status' => 'finished', 'date' => now()->subDays($daysAgo), ...$competition], checkpoints: 2, status: 'finished');
        $race->competitors()->syncWithoutDetaching([$user->id => ['registered_at' => now()]]);
        $run = Run::factory()->create(['competition_id' => $race->id, 'user_id' => $user->id, 'started_at' => now()->subDays($daysAgo), 'finished_at' => now()->subDays($daysAgo)->addMinutes($minutes)]);

        foreach ($race->checkpoints as $i => $checkpoint) {
            $run->scans()->create(['checkpoint_id' => $checkpoint->id, 'scanned_at' => $run->started_at->copy()->addMinutes($minutes), 'points_awarded' => $checkpoint->points]);
        }

        return $run;
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/en/profile')->assertRedirect('/en/login');
    }

    public function test_shows_the_person_and_their_race_history_newest_first_with_rank_score_and_time(): void
    {
        $me = User::factory()->create(['name' => 'Ivan', 'email' => 'ivan@example.com']);
        $older = $this->raced($me, 'Older race', 30, 20);
        $newer = $this->raced($me, 'Newer race', 12, 3);
        // Someone faster in the older race pushes Ivan to 2nd there.
        $rival = User::factory()->create();
        $older->competition->competitors()->attach($rival, ['registered_at' => now()]);
        $r = Run::factory()->create(['competition_id' => $older->competition_id, 'user_id' => $rival->id, 'started_at' => now()->subDays(20), 'finished_at' => now()]);
        foreach ($older->competition->checkpoints as $cp) {
            $r->scans()->create(['checkpoint_id' => $cp->id, 'scanned_at' => $r->started_at->copy()->addMinutes(10), 'points_awarded' => 10]);
        }

        $this->actingAs($me)->get('/en/profile')->assertInertia(fn (Assert $p) => $p
            ->component('profile/Show')
            ->where('profile.name', 'Ivan')
            ->where('profile.email', 'ivan@example.com')
            ->has('history', 2)
            ->where('history.0.competition.name', 'Newer race')
            ->where('history.0.rank', 1)
            ->where('history.0.score', 20)
            ->where('history.0.time', 12 * 60)
            ->where('history.0.completed', true)
            ->where('history.1.competition.name', 'Older race')
            ->where('history.1.rank', 2)
            ->where('stats.races', 2)
            ->where('stats.completed', 2)
            ->where('stats.podiums', 2)
            ->where('stats.best_rank', 1));
    }

    public function test_only_my_own_runs_appear_and_drafts_are_hidden(): void
    {
        $me = User::factory()->create();
        $someoneElse = User::factory()->create();
        $this->raced($someoneElse, 'Not mine', 10, 5);
        $draft = $this->competition(status: 'inactive');
        Run::factory()->create(['competition_id' => $draft->id, 'user_id' => $me->id]);

        $this->actingAs($me)->get('/en/profile')->assertInertia(fn (Assert $p) => $p->has('history', 0)->where('stats.races', 0)->where('stats.best_rank', null));
    }

    public function test_a_disqualified_run_has_no_rank_and_does_not_count_as_a_podium(): void
    {
        $me = User::factory()->create();
        $run = $this->raced($me, 'Shortcut race', 10, 4);
        $run->update(['disqualified_at' => now(), 'disqualified_reason' => 'Shortcut']);

        $this->actingAs($me)->get('/en/profile')->assertInertia(fn (Assert $p) => $p
            ->where('history.0.dnf', true)
            ->where('history.0.rank', null)
            ->where('stats.podiums', 0)
            ->where('stats.best_rank', null));
    }

    public function test_a_live_race_is_flagged_and_upcoming_lists_registrations_without_a_run(): void
    {
        $me = User::factory()->create();
        $live = $this->competition(['name' => 'Live now']);
        $live->competitors()->attach($me, ['registered_at' => now()]);
        $this->startRun($me, $live);
        $soon = $this->competition(['name' => 'Next month', 'date' => now()->addMonth()], status: 'active');
        $soon->competitors()->attach($me, ['registered_at' => now()]);
        $notRegistered = $this->competition(['name' => 'Not signed up'], status: 'active');

        $this->actingAs($me)->get('/en/profile')->assertInertia(fn (Assert $p) => $p
            ->where('history.0.live', true)
            ->has('upcoming', 1)
            ->where('upcoming.0.name', 'Next month'));
    }

    public function test_user_can_change_their_name_without_touching_verification(): void
    {
        $me = User::factory()->create(['name' => 'Ivan', 'email' => 'ivan@example.com']);

        $this->actingAs($me)->put('/en/profile', ['name' => 'Ivan Petrov', 'email' => 'IVAN@example.com'])
            ->assertRedirect('/en/profile')
            ->assertSessionHasNoErrors();

        $me->refresh();
        $this->assertSame('Ivan Petrov', $me->name);
        $this->assertNotNull($me->email_verified_at);
    }

    public function test_user_can_change_and_clear_their_phone(): void
    {
        $me = User::factory()->create(['email' => 'ivan@example.com', 'phone' => '111']);

        $this->actingAs($me)->put('/en/profile', ['name' => $me->name, 'email' => $me->email, 'phone' => ' 222 333 '])->assertSessionHasNoErrors();
        $this->assertSame('222 333', $me->fresh()->phone);

        $this->actingAs($me)->put('/en/profile', ['name' => $me->name, 'email' => $me->email, 'phone' => ''])->assertSessionHasNoErrors();
        $this->assertNull($me->fresh()->phone);
        $this->assertNotNull($me->fresh()->email_verified_at);
    }

    public function test_changing_email_needs_the_current_password_and_requires_verification_again(): void
    {
        Notification::fake();
        $me = User::factory()->create(['email' => 'old@example.com', 'password' => 'secret-pass-1', 'password_set_at' => now()]);

        $this->actingAs($me)->put('/en/profile', ['name' => $me->name, 'email' => 'new@example.com'])
            ->assertSessionHasErrors('current_password');
        $this->assertSame('old@example.com', $me->fresh()->email);

        $this->actingAs($me)->put('/en/profile', ['name' => $me->name, 'email' => 'new@example.com', 'current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($me)->put('/en/profile', ['name' => $me->name, 'email' => 'new@example.com', 'current_password' => 'secret-pass-1'])
            ->assertSessionHasNoErrors();

        $me->refresh();
        $this->assertSame('new@example.com', $me->email);
        $this->assertNull($me->email_verified_at);
        Notification::assertSentTo($me, VerifyEmail::class);
    }

    public function test_email_must_be_unique_and_cannot_be_removed_once_set(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $me = User::factory()->create(['email' => 'me@example.com']);

        $this->actingAs($me)->put('/en/profile', ['name' => 'Me', 'email' => 'taken@example.com', 'current_password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->actingAs($me)->put('/en/profile', ['name' => 'Me', 'email' => ''])
            ->assertSessionHasErrors('email');
    }

    public function test_guests_cannot_update_a_profile(): void
    {
        $this->put('/en/profile', ['name' => 'X', 'email' => 'x@example.com'])->assertRedirect('/en/login');
    }
}
