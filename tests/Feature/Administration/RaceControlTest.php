<?php

namespace Tests\Feature\Administration;

use App\Events\RunFinished;
use App\Events\ScanRecorded;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class RaceControlTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizer = User::factory()->organizer()->create(['name' => 'Olga Organizer']);
    }

    private function as(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->organizer)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    /** @return array{0: Competition, 1: User, 2: Run, 3: string} competition, runner, run, device token */
    private function race(array $state = [], int $checkpoints = 3): array
    {
        $competition = $this->competition($state, $checkpoints);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);

        return [$competition, $runner, $runner->runs()->firstOrFail(), $device];
    }

    private function scanVia($user, string $device, $checkpoint)
    {
        return $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $checkpoint->qr_token]);
    }

    public function test_the_page_lists_runners_checkpoints_and_the_audit_log(): void
    {
        [$competition, $runner, $run] = $this->race();
        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'Gave up, tired'])->assertOk();

        $this->as()->get("/en/administration/competitions/{$competition->id}/race-control")->assertInertia(fn (Assert $p) => $p
            ->component('administration/competitions/RaceControl')
            ->has('ranking', 1)
            ->where('ranking.0.run_id', $run->id)
            ->has('checkpoints', 3)
            ->has('corrections', 1)
            ->where('corrections.0.action', 'finish')
            ->where('corrections.0.organizer', 'Olga Organizer')
            ->where('corrections.0.runner', $runner->name)
            ->where('corrections.0.note', 'Gave up, tired'));
    }

    public function test_the_audit_log_names_checkpoints_in_the_page_language(): void
    {
        [$competition, , $run] = $this->race();
        $cp2 = $this->checkpoint($competition, 2);
        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $cp2->id, 'note' => 'QR code was torn'])->assertOk();
        $page = "/administration/competitions/{$competition->id}/race-control";

        $this->as()->get("/en{$page}")->assertInertia(fn (Assert $p) => $p->where('corrections.0.checkpoint', "CP2 {$cp2->name}"));
        $this->as()->get("/bg{$page}")->assertInertia(fn (Assert $p) => $p->where('corrections.0.checkpoint', "КТ2 {$cp2->name}"));
    }

    public function test_adding_a_scan_records_it_as_manual_ignores_course_order_and_is_audited(): void
    {
        [$competition, , $run] = $this->race(); // sequential: CP3 is far out of order
        $cp3 = $this->checkpoint($competition, 3);
        Event::fake([ScanRecorded::class, RunFinished::class]);

        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $cp3->id, 'note' => 'QR code was torn'])->assertOk();

        $scan = $run->scans()->firstOrFail();
        $this->assertTrue($scan->manual);
        $this->assertSame(10, $scan->points_awarded);
        $this->assertSame('add_scan', $run->corrections()->first()->action);
        $this->assertSame($cp3->id, $run->corrections()->first()->checkpoint_id);
        Event::assertDispatched(ScanRecorded::class);
        Event::assertNotDispatched(RunFinished::class);
    }

    public function test_adding_the_last_checkpoint_finishes_the_run(): void
    {
        [$competition, , $run] = $this->race(checkpoints: 1);
        Event::fake([RunFinished::class]);

        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'Phone died'])->assertOk();

        $this->assertTrue($run->fresh()->isFinished());
        Event::assertDispatched(RunFinished::class);
    }

    public function test_a_manual_scan_may_carry_the_time_the_runner_really_arrived(): void
    {
        [$competition, , $run] = $this->race();
        $run->update(['started_at' => now()->subMinutes(30)]);
        $at = now()->subMinutes(12)->startOfSecond();

        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", [
            'checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'Seen by marshal', 'scanned_at' => $at->toIso8601String(),
        ])->assertOk();

        $this->assertTrue($run->scans()->first()->scanned_at->equalTo($at));
    }

    public function test_add_scan_validation(): void
    {
        [$competition, , $run] = $this->race();
        $foreign = $this->checkpoint($this->competition(), 1);
        $cp = $this->checkpoint($competition, 1);
        $post = fn (array $d) => $this->as()->postJson("/en/administration/runs/{$run->id}/scans", $d);

        $post(['note' => 'x'.'yz'])->assertJsonValidationErrors('checkpoint_id');
        $post(['checkpoint_id' => 'nope', 'note' => 'because'])->assertJsonValidationErrors('checkpoint_id');
        $post(['checkpoint_id' => $foreign->id, 'note' => 'because'])->assertJsonValidationErrors('checkpoint_id'); // other competition
        $post(['checkpoint_id' => $cp->id])->assertJsonValidationErrors('note');
        $post(['checkpoint_id' => $cp->id, 'note' => 'ab'])->assertJsonValidationErrors('note');
        $post(['checkpoint_id' => $cp->id, 'note' => str_repeat('a', 501)])->assertJsonValidationErrors('note');
        $post(['checkpoint_id' => $cp->id, 'note' => 'because', 'scanned_at' => now()->addHour()->toIso8601String()])->assertJsonValidationErrors('scanned_at');
        $post(['checkpoint_id' => $cp->id, 'note' => 'because', 'scanned_at' => $run->started_at->subHour()->toIso8601String()])->assertJsonValidationErrors('scanned_at');

        $this->assertSame(0, $run->scans()->count());
    }

    public function test_the_same_checkpoint_cannot_be_added_twice(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $this->scanVia($runner, $device, $this->checkpoint($competition, 1))->assertCreated();

        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'again'])
            ->assertUnprocessable()->assertJson(['code' => 'already_scanned']);
    }

    public function test_removing_a_scan_reopens_a_run_that_was_finished_by_completing_the_course(): void
    {
        [$competition, $runner, $run, $device] = $this->race(checkpoints: 2);
        $this->scanVia($runner, $device, $this->checkpoint($competition, 1))->assertCreated();
        $this->scanVia($runner, $device, $this->checkpoint($competition, 2))->assertCreated();
        $this->assertTrue($run->fresh()->isFinished());
        $scan = $run->scans()->orderByDesc('scanned_at')->first();

        $this->as()->deleteJson("/en/administration/runs/{$run->id}/scans/{$scan->id}", ['note' => 'Scanned by a friend'])->assertOk();

        $this->assertFalse($run->fresh()->isFinished());
        $this->assertSame(1, $run->scans()->count());
        $this->assertSame('remove_scan', $run->corrections()->first()->action);
    }

    public function test_removing_a_scan_does_not_reopen_a_run_closed_by_the_time_limit_or_dnf(): void
    {
        [$competition, , $run] = $this->race(['time_limit_minutes' => 10], checkpoints: 2);
        $run->update(['started_at' => now()->subMinutes(30), 'finished_at' => now()->subMinutes(20)]);
        $scan = $run->scans()->create(['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'scanned_at' => now()->subMinutes(25), 'points_awarded' => 10]);

        $this->as()->deleteJson("/en/administration/runs/{$run->id}/scans/{$scan->id}", ['note' => 'mistake'])->assertOk();

        $this->assertTrue($run->fresh()->isFinished());
    }

    public function test_a_scan_of_another_run_cannot_be_removed_through_this_run(): void
    {
        [$competition, , $run] = $this->race();
        [, , $otherRun] = $this->race();
        $foreignScan = $otherRun->scans()->create(['checkpoint_id' => $this->checkpoint($otherRun->competition, 1)->id, 'scanned_at' => now(), 'points_awarded' => 10]);

        $this->as()->deleteJson("/en/administration/runs/{$run->id}/scans/{$foreignScan->id}", ['note' => 'sneaky'])->assertNotFound();

        $this->assertNotNull($foreignScan->fresh());
    }

    public function test_finishing_a_run_keeps_the_scans_and_stops_further_scanning(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $this->scanVia($runner, $device, $this->checkpoint($competition, 1))->assertCreated();
        Event::fake([RunFinished::class]);

        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'Back at base'])->assertOk();

        $this->assertTrue($run->fresh()->isFinished());
        $this->assertSame(1, $run->scans()->count());
        Event::assertDispatched(RunFinished::class);
        $this->scanVia($runner, $device, $this->checkpoint($competition, 2))->assertUnprocessable()->assertJson(['code' => 'run_finished']);
    }

    public function test_disqualified_runners_are_ranked_last_without_a_rank_and_cannot_scan(): void
    {
        [$competition, $cheat, $cheatRun, $cheatDevice] = $this->race(['type' => 'free_order']);
        $honest = $this->registered($competition);
        $honestDevice = $this->startRun($honest, $competition);
        // The cheat is ahead on points before being disqualified.
        $this->scanVia($cheat, $cheatDevice, $this->checkpoint($competition, 1))->assertCreated();
        $this->scanVia($cheat, $cheatDevice, $this->checkpoint($competition, 2))->assertCreated();
        $this->scanVia($honest, $honestDevice, $this->checkpoint($competition, 1))->assertCreated();

        $this->as()->postJson("/en/administration/runs/{$cheatRun->id}/disqualify", ['reason' => 'Took a shortcut by bike'])->assertOk();

        $rows = $this->actingAs($honest)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');
        $this->assertSame([$honest->id, $cheat->id], array_column($rows, 'user_id'));
        $this->assertSame([1, null], array_column($rows, 'rank'));
        $this->assertSame([false, true], array_column($rows, 'dnf'));
        $this->assertSame('Took a shortcut by bike', $rows[1]['dnf_reason']);
        $this->scanVia($cheat, $cheatDevice, $this->checkpoint($competition, 3))->assertUnprocessable();
    }

    public function test_disqualify_and_reinstate_guards_and_effects(): void
    {
        [$competition, , $run] = $this->race();
        $dq = fn () => $this->as()->postJson("/en/administration/runs/{$run->id}/disqualify", ['reason' => 'Shortcut']);
        $reinstate = fn () => $this->as()->deleteJson("/en/administration/runs/{$run->id}/disqualify", ['note' => 'Marshal error']);

        $reinstate()->assertUnprocessable()->assertJson(['code' => 'not_disqualified']);
        $dq()->assertOk();
        $dq()->assertUnprocessable()->assertJson(['code' => 'already_disqualified']);
        $this->assertTrue($run->fresh()->isDisqualified());

        $reinstate()->assertOk();
        $fresh = $run->fresh();
        $this->assertFalse($fresh->isDisqualified());
        $this->assertNull($fresh->disqualified_reason);
        $this->assertFalse($fresh->isFinished()); // live race, course not complete: back on course
        $this->assertSame(['disqualify', 'reinstate'], $run->corrections()->orderBy('created_at')->pluck('action')->all());
    }

    public function test_reasons_are_mandatory(): void
    {
        [, , $run] = $this->race();

        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", [])->assertJsonValidationErrors('note');
        $this->as()->postJson("/en/administration/runs/{$run->id}/disqualify", ['reason' => 'x'])->assertJsonValidationErrors('reason');
        $this->as()->deleteJson("/en/administration/runs/{$run->id}/disqualify", [])->assertJsonValidationErrors('note');
        $this->assertSame(0, $run->corrections()->count());
    }

    public function test_corrections_are_refused_for_races_that_have_not_started(): void
    {
        $competition = $this->competition(status: 'active');
        $runner = User::factory()->create();
        $competition->competitors()->attach($runner, ['registered_at' => now()]);
        $run = Run::factory()->create(['competition_id' => $competition->id, 'user_id' => $runner->id]);

        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'whatever'])
            ->assertUnprocessable()->assertJson(['code' => 'run_not_correctable']);
    }

    public function test_finished_races_can_still_be_corrected(): void
    {
        [$competition, , $run] = $this->race(checkpoints: 2);
        $competition->update(['status' => 'finished']);

        $this->as()->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'Late fix'])->assertOk();

        $this->assertSame(1, $run->scans()->count());
    }

    public function test_only_organizers_with_a_confirmed_password_can_correct(): void
    {
        [$competition, $runner, $run] = $this->race();
        $cp = $this->checkpoint($competition, 1);
        $payload = ['checkpoint_id' => $cp->id, 'note' => 'because'];

        $this->actingAs($runner)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/scans", $payload)->assertForbidden();
        $this->actingAs($runner)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->get("/en/administration/competitions/{$competition->id}/race-control")->assertForbidden();
        $this->assertSame(0, $run->scans()->count());
    }

    public function test_organizers_must_confirm_their_password(): void
    {
        [, , $run] = $this->race();

        $this->actingAs($this->organizer)->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'because'])->assertStatus(423);
    }

    public function test_removing_a_scan_does_not_send_back_out_a_runner_the_organizer_finished(): void
    {
        [$competition, $runner, $run, $device] = $this->race(checkpoints: 3);
        $this->scanVia($runner, $device, $this->checkpoint($competition, 1))->assertCreated();
        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'Gave up, went home'])->assertOk();
        $this->assertSame(\App\Enums\RunEnd::Organizer, $run->fresh()->finish_reason);

        $scan = $run->scans()->firstOrFail();
        $this->as()->deleteJson("/en/administration/runs/{$run->id}/scans/{$scan->id}", ['note' => 'Mis-scan'])->assertOk();

        $this->assertNotNull($run->fresh()->finished_at);
    }

    public function test_removing_a_scan_from_a_completed_course_reopens_it_and_forgets_the_reason(): void
    {
        [$competition, $runner, $run, $device] = $this->race(checkpoints: 2);
        $this->scanVia($runner, $device, $this->checkpoint($competition, 1))->assertCreated();
        $this->scanVia($runner, $device, $this->checkpoint($competition, 2))->assertCreated();
        $this->assertSame(\App\Enums\RunEnd::Course, $run->fresh()->finish_reason);

        $scan = $run->scans()->where('checkpoint_id', $this->checkpoint($competition, 2)->id)->firstOrFail();
        $this->as()->deleteJson("/en/administration/runs/{$run->id}/scans/{$scan->id}", ['note' => 'Scanned the wrong code'])->assertOk();

        $this->assertNull($run->fresh()->finished_at);
        $this->assertNull($run->fresh()->finish_reason);
    }

    public function test_reinstating_reopens_only_a_run_the_dnf_closed(): void
    {
        // DNF while still on the course: reinstating sends the runner back out.
        [, , $open] = $this->race();
        $this->as()->postJson("/en/administration/runs/{$open->id}/disqualify", ['reason' => 'Cut through the fence'])->assertOk();
        $this->assertSame(\App\Enums\RunEnd::Disqualified, $open->fresh()->finish_reason);
        $this->as()->deleteJson("/en/administration/runs/{$open->id}/disqualify", ['note' => 'It was a gate'])->assertOk();
        $this->assertNull($open->fresh()->finished_at);

        // Finished by the organizer, then DNF, then reinstated: still finished, for the organizer's reason.
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();
        $this->as()->postJson("/en/administration/runs/{$run->id}/finish", ['note' => 'Back at base'])->assertOk();
        $this->as()->postJson("/en/administration/runs/{$run->id}/disqualify", ['reason' => 'Wrong course'])->assertOk();
        $this->as()->deleteJson("/en/administration/runs/{$run->id}/disqualify", ['note' => 'Our mistake'])->assertOk();

        $this->assertNotNull($run->fresh()->finished_at);
        $this->assertSame(\App\Enums\RunEnd::Organizer, $run->fresh()->finish_reason);
    }

    public function test_reinstating_after_the_time_limit_keeps_the_run_closed(): void
    {
        [, , $run] = $this->race(['time_limit_minutes' => 10]);
        $this->as()->postJson("/en/administration/runs/{$run->id}/disqualify", ['reason' => 'Shortcut'])->assertOk();
        $this->travel(15)->minutes();

        $this->as()->deleteJson("/en/administration/runs/{$run->id}/disqualify", ['note' => 'No shortcut after all'])->assertOk();

        $this->assertNotNull($run->fresh()->finished_at);
        $this->assertSame(\App\Enums\RunEnd::TimeLimit, $run->fresh()->finish_reason);
    }

    public function test_closing_the_race_records_why_open_runs_ended(): void
    {
        [$competition, , $run] = $this->race();

        $this->as()->putJson("/en/competitions/{$competition->id}/status", ['status' => 'finished'])->assertOk();

        $this->assertSame(\App\Enums\RunEnd::RaceClosed, $run->fresh()->finish_reason);
    }
}
