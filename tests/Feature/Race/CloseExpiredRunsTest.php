<?php

namespace Tests\Feature\Race;

use App\Actions\CloseExpiredRuns;
use App\Events\RunFinished;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class CloseExpiredRunsTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private function runStartedMinutesAgo(Competition $competition, int $minutes): Run
    {
        return Run::factory()->create([
            'competition_id' => $competition->id,
            'user_id' => $this->registered($competition)->id,
            'started_at' => now()->subMinutes($minutes)->startOfSecond(),
        ]);
    }

    public function test_a_run_past_its_time_limit_is_closed_at_the_deadline_without_any_scan(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 30]);
        $run = $this->runStartedMinutesAgo($competition, 45);
        Event::fake([RunFinished::class]);

        $this->artisan('race:close-expired-runs')->expectsOutput('Closed 1 expired run.')->assertSuccessful();

        // Closed at its deadline (start + 30 min), not at the moment the command ran.
        $this->assertTrue($run->fresh()->finished_at->equalTo($run->started_at->copy()->addMinutes(30)));
        Event::assertDispatched(RunFinished::class, fn ($e) => $e->competitionId === $competition->id && $e->userId === $run->user_id);
    }

    public function test_a_run_still_inside_its_limit_is_left_running(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 30]);
        $run = $this->runStartedMinutesAgo($competition, 10);
        Event::fake([RunFinished::class]);

        $this->artisan('race:close-expired-runs')->assertSuccessful();

        $this->assertNull($run->fresh()->finished_at);
        Event::assertNotDispatched(RunFinished::class);
    }

    public function test_races_without_a_time_limit_are_never_touched(): void
    {
        $competition = $this->competition(['time_limit_minutes' => null]);
        $run = $this->runStartedMinutesAgo($competition, 600);

        (new CloseExpiredRuns)();

        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_runs_that_are_already_closed_keep_their_finish_time_and_are_not_announced_again(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 30]);
        $run = $this->runStartedMinutesAgo($competition, 45);
        $finished = now()->subMinutes(20)->startOfSecond();
        $run->update(['finished_at' => $finished]);
        Event::fake([RunFinished::class]);

        $this->assertSame(0, (new CloseExpiredRuns)());

        $this->assertTrue($run->fresh()->finished_at->equalTo($finished));
        Event::assertNotDispatched(RunFinished::class);
    }

    public function test_only_live_races_are_considered(): void
    {
        $draft = $this->competition(['time_limit_minutes' => 30], status: 'active');
        $run = $this->runStartedMinutesAgo($draft, 45);

        $this->assertSame(0, (new CloseExpiredRuns)());

        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_every_expired_run_is_closed_not_only_the_first_page(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 5]);
        foreach (range(1, 250) as $i) {
            Run::factory()->create(['competition_id' => $competition->id, 'user_id' => User::factory()->create()->id, 'started_at' => now()->subMinutes(10)]);
        }

        $this->assertSame(250, (new CloseExpiredRuns)());
        $this->assertSame(0, $competition->runs()->whereNull('finished_at')->count());
    }

    public function test_a_scan_made_before_the_deadline_is_still_accepted_after_the_run_was_closed(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 30]);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();
        $run->update(['started_at' => now()->subMinutes(45)]);

        (new CloseExpiredRuns)();
        $this->assertNotNull($run->fresh()->finished_at);

        // The phone scanned 20 minutes into the race while offline, and uploads only now.
        $this->actingAs($runner)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', [
            'token' => $this->checkpoint($competition, 1)->qr_token,
            'scanned_at' => now()->subMinutes(25)->toIso8601String(),
            'client_id' => (string) Str::uuid(),
        ])->assertCreated();
    }
}
