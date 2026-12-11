<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class HomeDashboardTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    /** Finishes a run by scanning every checkpoint, `$minutes` after it started. */
    private function finishRun(Competition $competition, User $user, int $minutes): Run
    {
        $run = Run::factory()->create([
            'competition_id' => $competition->id, 'user_id' => $user->id,
            'started_at' => now()->subHour(), 'finished_at' => now(),
        ]);
        foreach ($competition->checkpoints as $checkpoint) {
            $run->scans()->create([
                'checkpoint_id' => $checkpoint->id,
                'scanned_at' => $run->started_at->copy()->addMinutes($minutes),
                'points_awarded' => $checkpoint->points,
            ]);
        }

        return $run;
    }

    public function test_guests_get_the_welcome_screen_without_numbers(): void
    {
        $this->competition();

        $this->get('/en')->assertInertia(fn (Assert $p) => $p->component('Home')->missing('stats')->missing('active'));
    }

    public function test_headline_numbers_exclude_drafts(): void
    {
        $live = $this->competition(['date' => now()]);
        $this->competition(status: 'active');
        $this->competition(status: 'inactive');
        $this->finishRun($live, User::factory()->create(), 10);
        $this->startRun($this->registered($live), $live);

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p
            ->where('stats.competitions', 2)
            ->where('stats.active_runners', 1)
            ->where('stats.races_today', 1));
    }

    public function test_average_finish_time_only_counts_completed_courses(): void
    {
        $competition = $this->competition(checkpoints: 2);
        $this->finishRun($competition, User::factory()->create(), 10);
        $this->finishRun($competition, User::factory()->create(), 20);
        // Closed by the time limit before reaching the end: must not drag the average down.
        $partial = Run::factory()->create(['competition_id' => $competition->id, 'finished_at' => now(), 'started_at' => now()->subHour()]);
        $partial->scans()->create(['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'scanned_at' => now()->subMinutes(55), 'points_awarded' => 10]);

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p->where('stats.avg_finish_seconds', 15 * 60));
    }

    public function test_average_is_null_when_nobody_has_finished(): void
    {
        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p->where('stats.avg_finish_seconds', null));
    }

    public function test_live_and_upcoming_are_separate_lists_that_flag_registration_and_hide_drafts(): void
    {
        $open = $this->competition(['name' => 'Open one', 'date' => now()->addDay()], status: 'active');
        $live = $this->competition(['name' => 'Live one', 'date' => now()->addDays(5)]);
        $this->competition(['name' => 'Secret draft'], status: 'inactive');
        $me = $this->registered($open);

        $this->actingAs($me)->get('/en')->assertInertia(fn (Assert $p) => $p
            ->has('active', 1)
            ->where('active.0.name', 'Live one')
            ->where('active.0.registered', false)
            ->has('upcoming', 1)
            ->where('upcoming.0.name', 'Open one')
            ->where('upcoming.0.registered', true));
    }

    public function test_past_results_show_winner_and_real_finishers(): void
    {
        $race = $this->competition(['name' => 'Done cup', 'status' => 'finished'], checkpoints: 2, status: 'finished');
        $winner = User::factory()->create(['name' => 'Fast Kid']);
        $this->finishRun($race, $winner, 5);
        $this->finishRun($race, User::factory()->create(['name' => 'Slow Kid']), 30);
        $this->registered($race); // registered, never ran: not a finisher

        $this->actingAs(User::factory()->create())->get('/en')->assertInertia(fn (Assert $p) => $p
            ->has('past', 1)
            ->where('past.0.name', 'Done cup')
            ->where('past.0.winner', 'Fast Kid')
            ->where('past.0.finishers', 2));
    }
}
