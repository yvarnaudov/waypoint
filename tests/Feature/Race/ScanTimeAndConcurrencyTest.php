<?php

namespace Tests\Feature\Race;

use App\Models\Competition;
use App\Models\Run;
use App\Models\Scan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class ScanTimeAndConcurrencyTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    /** @return array{0: Competition, 1: User, 2: Run, 3: string} */
    private function race(array $state = [], int $checkpoints = 3): array
    {
        $competition = $this->competition($state, $checkpoints);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();
        $run->update(['started_at' => now()->subHour()]);

        return [$competition, $runner, $run, $device];
    }

    private function upload(User $user, string $device, $checkpoint, ?Carbon $at = null)
    {
        return $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', array_filter([
            'token' => $checkpoint->qr_token,
            'scanned_at' => $at?->toIso8601String(),
            'client_id' => $at ? (string) Str::uuid() : null,
        ]));
    }

    private function scannedAt(Run $run, $checkpoint): Carbon
    {
        return $run->scans()->where('checkpoint_id', $checkpoint->id)->firstOrFail()->scanned_at;
    }

    public function test_a_sequential_scan_cannot_be_backdated_before_the_checkpoint_that_comes_before_it(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $cp1At = now()->subMinutes(30)->startOfSecond();
        $this->upload($runner, $device, $this->checkpoint($competition, 1), $cp1At)->assertCreated();

        // CP2's clue only appeared after CP1, so "10 minutes before CP1" is impossible: it is recorded at CP1's time.
        $this->upload($runner, $device, $this->checkpoint($competition, 2), $cp1At->copy()->subMinutes(10))->assertCreated();

        $this->assertTrue($this->scannedAt($run, $this->checkpoint($competition, 2))->equalTo($cp1At));
    }

    public function test_an_honest_offline_sequential_scan_keeps_its_time(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(30))->assertCreated();
        $cp2At = now()->subMinutes(12)->startOfSecond();

        $this->upload($runner, $device, $this->checkpoint($competition, 2), $cp2At)->assertCreated();

        $this->assertTrue($this->scannedAt($run, $this->checkpoint($competition, 2))->equalTo($cp2At));
    }

    public function test_free_order_scans_have_no_ordering_floor(): void
    {
        [$competition, $runner, $run, $device] = $this->race(['type' => 'free_order']);
        $this->upload($runner, $device, $this->checkpoint($competition, 1), now()->subMinutes(10))->assertCreated();
        $earlier = now()->subMinutes(40)->startOfSecond();

        $this->upload($runner, $device, $this->checkpoint($competition, 2), $earlier)->assertCreated();

        $this->assertTrue($this->scannedAt($run, $this->checkpoint($competition, 2))->equalTo($earlier));
    }

    public function test_a_scan_cannot_predate_the_location_the_runner_paid_to_see(): void
    {
        [$competition, $runner, $run, $device] = $this->race(['type' => 'free_order', 'location_visibility' => 'on_request']);
        $cp = $this->checkpoint($competition, 2);

        $this->travel(-15)->minutes();
        $this->actingAs($runner)->postJson("/en/checkpoints/{$cp->id}/reveal-location")->assertOk();
        $revealedAt = now()->startOfSecond();
        $this->travelBack();

        $this->upload($runner, $device, $cp, $revealedAt->copy()->subMinutes(20))->assertCreated();

        $this->assertTrue($this->scannedAt($run, $cp)->equalTo($revealedAt));
    }

    public function test_an_organizers_estimate_does_not_set_a_floor(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        // The organizer records CP1 by hand, guessing a time later than the kid really got there.
        $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'Dead phone', 'scanned_at' => now()->subMinutes(5)->toIso8601String()])
            ->assertOk();
        $cp2At = now()->subMinutes(20)->startOfSecond();

        $this->upload($runner, $device, $this->checkpoint($competition, 2), $cp2At)->assertCreated();

        $this->assertTrue($this->scannedAt($run, $this->checkpoint($competition, 2))->equalTo($cp2At));
    }

    public function test_a_duplicate_that_slips_past_the_checks_is_refused_cleanly_not_with_a_server_error(): void
    {
        [$competition, $runner, $run, $device] = $this->race();
        $cp = $this->checkpoint($competition, 1);

        // Stand-in for a concurrent request that inserts the same checkpoint just before ours does.
        Scan::creating(function (Scan $scan) {
            DB::table('scans')->insert([
                'id' => (string) Str::uuid(), 'run_id' => $scan->run_id, 'checkpoint_id' => $scan->checkpoint_id,
                'scanned_at' => now(), 'points_awarded' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->upload($runner, $device, $cp)->assertUnprocessable()->assertJson(['code' => 'already_scanned']);
    }
}
