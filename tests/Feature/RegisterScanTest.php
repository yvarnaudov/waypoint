<?php

namespace Tests\Feature;

use App\Actions\RegisterScan;
use App\Enums\CompetitionStatus;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterScanTest extends TestCase
{
    use RefreshDatabase;

    private function race(bool $freeOrder = false, int $checkpoints = 3, array $attributes = []): array
    {
        $competition = Competition::factory()->started()->state($attributes);
        $competition = ($freeOrder ? $competition->freeOrder() : $competition)->create();

        $cps = collect(range(1, $checkpoints))->map(fn ($n) => Checkpoint::factory()->create([
            'competition_id' => $competition->id,
            'order' => $n,
        ]));

        $user = User::factory()->create();
        $competition->competitors()->attach($user, ['registered_at' => now()]);
        $run = Run::factory()->create(['competition_id' => $competition->id, 'user_id' => $user->id]);

        return [$competition, $cps, $user, $run];
    }

    private function scan(User $user, Checkpoint $checkpoint, ?string $device)
    {
        return app(RegisterScan::class)($user, $checkpoint->fresh('competition'), $device);
    }

    private function assertRejected(ScanFailure $expected, callable $scan): void
    {
        try {
            $scan();
        } catch (ScanRejected $e) {
            $this->assertSame($expected, $e->failure);

            return;
        }

        $this->fail("Expected scan to be rejected with {$expected->value}.");
    }

    public function test_sequential_scan_in_order_succeeds_and_awards_points(): void
    {
        [, $cps, $user, $run] = $this->race();

        $scan = $this->scan($user, $cps[0], $run->device_token);

        $this->assertSame(10, $scan->points_awarded);
        $this->assertFalse($scan->location_revealed);
        $this->assertNull($run->fresh()->finished_at);
    }

    public function test_sequential_out_of_order_scan_is_rejected(): void
    {
        [, $cps, $user, $run] = $this->race();

        $this->assertRejected(
            ScanFailure::PreviousCheckpointsMissing,
            fn () => $this->scan($user, $cps[1], $run->device_token),
        );
        $this->assertSame(0, $run->scans()->count());
    }

    public function test_free_order_allows_any_order_and_finishes_when_all_scanned(): void
    {
        [, $cps, $user, $run] = $this->race(freeOrder: true);

        $this->scan($user, $cps[2], $run->device_token);
        $this->scan($user, $cps[0], $run->device_token);
        $this->assertNull($run->fresh()->finished_at);

        $this->scan($user, $cps[1], $run->device_token);
        $this->assertNotNull($run->fresh()->finished_at);
    }

    public function test_sequential_run_finishes_on_last_checkpoint(): void
    {
        [, $cps, $user, $run] = $this->race(checkpoints: 2);

        $this->scan($user, $cps[0], $run->device_token);
        $this->scan($user, $cps[1], $run->device_token);

        $this->assertTrue($run->fresh()->isFinished());
    }

    public function test_rejects_when_competition_not_started(): void
    {
        [$competition, $cps, $user, $run] = $this->race();
        $competition->update(['status' => CompetitionStatus::Active]);

        $this->assertRejected(ScanFailure::CompetitionNotStarted, fn () => $this->scan($user, $cps[0], $run->device_token));
    }

    public function test_rejects_unregistered_user(): void
    {
        [, $cps, , $run] = $this->race();
        $stranger = User::factory()->create();

        $this->assertRejected(ScanFailure::NotRegistered, fn () => $this->scan($stranger, $cps[0], $run->device_token));
    }

    public function test_rejects_when_run_not_started(): void
    {
        [$competition, $cps] = $this->race();
        $other = User::factory()->create();
        $competition->competitors()->attach($other, ['registered_at' => now()]);

        $this->assertRejected(ScanFailure::RunNotStarted, fn () => $this->scan($other, $cps[0], 'x'));
    }

    public function test_rejects_duplicate_scan(): void
    {
        [, $cps, $user, $run] = $this->race();
        $this->scan($user, $cps[0], $run->device_token);

        $this->assertRejected(ScanFailure::AlreadyScanned, fn () => $this->scan($user, $cps[0], $run->device_token));
    }

    public function test_rejects_missing_and_wrong_device(): void
    {
        [, $cps, $user, $run] = $this->race();

        // The first scan binds the run to a phone; from then on any other phone is refused.
        $this->scan($user, $cps[0], $run->device_token);

        $this->assertRejected(ScanFailure::DeviceMissing, fn () => $this->scan($user, $cps[1], null));
        $this->assertRejected(ScanFailure::DeviceMismatch, fn () => $this->scan($user, $cps[1], 'another-device'));
    }

    public function test_rejects_scan_after_run_finished(): void
    {
        [, $cps, $user, $run] = $this->race(freeOrder: true, checkpoints: 1);
        $this->scan($user, $cps[0], $run->device_token);

        $this->assertRejected(ScanFailure::RunFinished, fn () => $this->scan($user, $cps[0], $run->device_token));
    }

    public function test_time_limit_closes_run_and_keeps_earlier_scans(): void
    {
        [, $cps, $user, $run] = $this->race(attributes: ['time_limit_minutes' => 30]);
        $run->update(['started_at' => now()->subMinutes(10)]);
        $this->scan($user, $cps[0], $run->device_token);

        $run->update(['started_at' => now()->subMinutes(31)]);

        $this->assertRejected(ScanFailure::TimeLimitExceeded, fn () => $this->scan($user, $cps[1], $run->device_token));
        $this->assertTrue($run->fresh()->isFinished());
        $this->assertSame(1, $run->scans()->count());
    }

    public function test_a_revealed_location_costs_its_share_of_each_checkpoints_own_points(): void
    {
        [, $cps, $user, $run] = $this->race(freeOrder: true, attributes: ['location_penalty_percent' => 40]);
        $cps[1]->update(['points' => 3]);
        $run->locationReveals()->create(['checkpoint_id' => $cps[0]->id, 'revealed_at' => now()]);
        $run->locationReveals()->create(['checkpoint_id' => $cps[1]->id, 'revealed_at' => now()]);

        $first = $this->scan($user, $cps[0], $run->device_token);
        $second = $this->scan($user, $cps[1], $run->device_token);

        $this->assertSame(6, $first->points_awarded); // 10 - 40%
        $this->assertTrue($first->location_revealed);
        $this->assertSame(2, $second->points_awarded); // 3 - round(1.2): a small checkpoint loses less
    }

    public function test_a_location_and_a_hint_together_never_take_a_checkpoint_below_zero(): void
    {
        [, $cps, $user, $run] = $this->race(freeOrder: true, attributes: ['location_penalty_percent' => 70, 'hint_penalty_percent' => 70]);
        $run->locationReveals()->create(['checkpoint_id' => $cps[0]->id, 'revealed_at' => now()]);
        $run->hintReveals()->create(['checkpoint_id' => $cps[0]->id, 'revealed_at' => now()]);

        $this->assertSame(0, $this->scan($user, $cps[0], $run->device_token)->points_awarded);
    }
}
