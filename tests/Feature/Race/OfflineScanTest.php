<?php

namespace Tests\Feature\Race;

use App\Events\RunFinished;
use App\Events\ScanRecorded;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class OfflineScanTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    /** @return array{0: Competition, 1: User, 2: Run, 3: string} */
    private function race(array $state = [], int $checkpoints = 3): array
    {
        $competition = $this->competition($state, $checkpoints);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();
        $run->update(['started_at' => now()->subHour()]); // an hour into the race

        return [$competition, $runner, $run, $device];
    }

    private function upload(User $user, string $device, $checkpoint, ?string $at = null, ?string $clientId = null)
    {
        return $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', array_filter([
            'token' => $checkpoint->qr_token,
            'scanned_at' => $at,
            'client_id' => $clientId,
        ]));
    }

    public function test_a_queued_scan_is_recorded_at_the_time_it_was_made_and_flagged_offline(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $made = now()->subMinutes(25)->startOfSecond();

        $this->upload($runner, $device, $this->checkpoint($competition, 1), $made->toIso8601String(), (string) Str::uuid())
            ->assertCreated()->assertJson(['duplicate' => false, 'checkpoint' => ['order' => 1, 'name' => 'CP1']]);

        $scan = $run->scans()->firstOrFail();
        $this->assertTrue($scan->scanned_at->equalTo($made));
        $this->assertTrue($scan->offline);
        $this->assertTrue($scan->received_at->isAfter($made));
    }

    public function test_a_live_scan_with_a_timestamp_is_not_flagged_offline(): void
    {
        [$competition, $runner, $run, $device] = $this->race();

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subSeconds(3)->toIso8601String(), (string) Str::uuid())->assertCreated();

        $this->assertFalse($run->scans()->first()->offline);
    }

    public function test_the_ranking_time_uses_when_the_scan_was_made_not_when_it_arrived(): void
    {
        [$competition, $runner, , $device] = $this->race();

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(40)->toIso8601String(), (string) Str::uuid())->assertCreated();

        // Started 60 min ago, scanned 40 min ago: 20 minutes, even though it was uploaded just now.
        $time = $this->actingAs($runner)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking.0.time');
        $this->assertEqualsWithDelta(20 * 60, $time, 2);
    }

    public function test_sending_the_same_scan_twice_records_it_once_and_returns_the_original(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $id = (string) Str::uuid();
        $cp = $this->checkpoint($competition, 1);
        $at = now()->subMinutes(10)->toIso8601String();
        Event::fake([ScanRecorded::class]);

        $first = $this->upload($runner, $device, $cp, $at, $id)->assertCreated();
        $again = $this->upload($runner, $device, $cp, $at, $id)->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame(1, $run->scans()->count());
        $this->assertSame($first->json('points_awarded'), $again->json('points_awarded'));
        Event::assertDispatchedTimes(ScanRecorded::class, 1);
    }

    public function test_a_resend_still_succeeds_after_the_run_has_since_finished(): void
    {
        [$competition, $runner, $run, $device] = $this->race(checkpoints: 1);
        $id = (string) Str::uuid();
        $cp = $this->checkpoint($competition, 1);
        $at = now()->subMinutes(5)->toIso8601String();

        $this->upload($runner, $device, $cp, $at, $id)->assertCreated()->assertJson(['finished' => true]);
        $this->assertTrue($run->fresh()->isFinished());

        $this->upload($runner, $device, $cp, $at, $id)->assertOk()->assertJson(['duplicate' => true, 'finished' => true]);
    }

    public function test_finishing_the_course_by_a_queued_scan_finishes_the_run_at_that_time(): void
    {
        [$competition, $runner, $run, $device] = $this->race(checkpoints: 1);
        Event::fake([RunFinished::class]);
        $made = now()->subMinutes(15)->startOfSecond();

        $this->upload($runner, $device, $this->checkpoint($competition, 1), $made->toIso8601String(), (string) Str::uuid())->assertCreated();

        $this->assertTrue($run->fresh()->finished_at->equalTo($made));
        Event::assertDispatched(RunFinished::class);
    }

    public function test_queued_scans_replayed_in_course_order_pass_the_sequential_rule_and_out_of_order_ones_do_not(): void
    {
        [$competition, $runner, $run, $device] = $this->race();

        $this->upload($runner, $device, $this->checkpoint($competition, 2), now()->subMinutes(20)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'previous_checkpoints_missing']);

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(30)->toIso8601String(), (string) Str::uuid())->assertCreated();
        $this->upload($runner, $device, $this->checkpoint($competition, 2), now()->subMinutes(20)->toIso8601String(), (string) Str::uuid())->assertCreated();

        $this->assertSame(2, $run->scans()->count());
    }

    public function test_a_future_timestamp_is_clamped_to_now_and_a_wildly_old_or_pre_start_one_is_refused(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $cp = fn ($n) => $this->checkpoint($competition, $n);

        $this->upload($runner, $device, $cp(1), now()->addHours(3)->toIso8601String(), (string) Str::uuid())->assertCreated();
        $this->assertEqualsWithDelta(now()->timestamp, $run->scans()->first()->scanned_at->timestamp, 3);

        // Before the runner started.
        $this->upload($runner, $device, $cp(2), now()->subHours(2)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'invalid_scan_time']);

        // Older than the offline window, even though it is after the start.
        $run->update(['started_at' => now()->subHours(10)]);
        $this->upload($runner, $device, $cp(2), now()->subHours(5)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'scan_too_old']);

        $this->assertSame(1, $run->scans()->count());
    }

    public function test_the_time_limit_is_judged_at_the_time_of_the_scan_not_the_upload(): void
    {
        [$competition, $runner, $run, $device] = $this->race(['time_limit_minutes' => 30]);
        // Started 60 minutes ago with a 30 minute limit, and the run was never closed (the phone was offline).

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(45)->toIso8601String(), (string) Str::uuid())
            ->assertCreated(); // made 15 minutes into the race: within the limit

        $this->upload($runner, $device, $this->checkpoint($competition, 2), now()->subMinutes(10)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'time_limit_exceeded']); // 50 minutes in: too late

        $this->assertSame(1, $run->scans()->count());
        $this->assertTrue($run->fresh()->isFinished());
    }

    public function test_a_scan_made_before_the_organizer_closed_the_race_still_counts_when_it_syncs_later(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $competition->update(['status' => 'finished']);
        $run->update(['finished_at' => now()->subMinutes(5)]);

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(20)->toIso8601String(), (string) Str::uuid())->assertCreated();

        $this->assertSame(1, $run->scans()->count());
        $this->assertTrue($run->fresh()->finished_at->isBefore(now()->subMinutes(4)), 'closing time must not move');
    }

    public function test_a_scan_made_after_the_run_was_closed_is_refused(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $competition->update(['status' => 'finished']);
        $run->update(['finished_at' => now()->subMinutes(30)]);

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(10)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'run_finished']);
    }

    public function test_a_disqualified_runner_cannot_sneak_scans_in_through_the_queue(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $run->update(['finished_at' => now()->subMinutes(2), 'disqualified_at' => now()->subMinutes(2)]);

        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(20)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'run_finished']);
    }

    public function test_a_live_scan_is_still_refused_once_the_race_is_closed(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $competition->update(['status' => 'finished']);

        $this->upload($runner, $device, $this->checkpoint($competition, 1))->assertUnprocessable()->assertJson(['code' => 'competition_not_started']);
    }

    public function test_the_device_check_still_applies_to_queued_scans(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $this->upload($runner, $device, $this->checkpoint($competition, 1))->assertCreated(); // locks the run to this phone

        $this->upload($runner, 'another-phone', $this->checkpoint($competition, 2), now()->subMinutes(5)->toIso8601String(), (string) Str::uuid())
            ->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
    }

    public function test_client_ids_are_only_unique_within_a_run(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $other = $this->registered($competition);
        $otherDevice = $this->startRun($other, $competition);
        $other->runs()->first()->update(['started_at' => now()->subHour()]);
        $id = (string) Str::uuid();
        $cp = $this->checkpoint($competition, 1);

        $this->upload($runner, $device, $cp, now()->subMinutes(5)->toIso8601String(), $id)->assertCreated();
        // The same client id from another runner is just another scan: ids are only unique within a run.
        $this->upload($other, $otherDevice, $cp, now()->subMinutes(4)->toIso8601String(), $id)->assertCreated()->assertJson(['duplicate' => false]);
    }

    public function test_input_validation(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $token = $this->checkpoint($competition, 1)->qr_token;
        $post = fn (array $d) => $this->actingAs($runner)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', ['token' => $token, ...$d]);

        $post(['client_id' => 'not-a-uuid'])->assertJsonValidationErrors('client_id');
        $post(['scanned_at' => 'yesterday-ish'])->assertJsonValidationErrors('scanned_at');
        $post(['scanned_at' => ['x']])->assertJsonValidationErrors('scanned_at');
    }

    public function test_race_control_can_see_which_scans_came_in_offline(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(30)->toIso8601String(), (string) Str::uuid())->assertCreated();

        $rows = $this->actingAs(User::factory()->create())->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');
        $this->assertTrue($rows[0]['scans'][0]['offline']);
    }
}
