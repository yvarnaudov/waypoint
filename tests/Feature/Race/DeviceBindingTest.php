<?php

namespace Tests\Feature\Race;

use App\Actions\CloseExpiredRuns;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class DeviceBindingTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizer = User::factory()->organizer()->create();
    }

    /** @return array{0: Competition, 1: User, 2: Run, 3: string} */
    private function race(int $checkpoints = 3, array $state = []): array
    {
        $competition = $this->competition($state, $checkpoints);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);

        return [$competition, $runner, $runner->runs()->firstOrFail(), $device];
    }

    /** A scan from the phone that holds `$device` (null: a phone with no cookie at all). */
    private function scanFrom(User $user, ?string $device, $checkpoint, array $extra = [])
    {
        $this->defaultCookies = []; // the test client keeps cookies between requests; a phone is only what we hand it here

        $request = $this->actingAs($user);
        if ($device !== null) {
            $request = $request->withCookie('device', $device)->withCredentials();
        }

        return $request->postJson('/en/scans', ['token' => $checkpoint->qr_token, ...$extra]);
    }

    private function organizer(): static
    {
        return $this->actingAs($this->organizer)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    private function deviceCookieOf($response): ?string
    {
        $cookie = $response->getCookie('device', decrypt: false);

        return $cookie ? CookieValuePrefix::remove(decrypt($cookie->getValue(), false)) : null;
    }

    public function test_before_the_first_scan_a_different_phone_takes_over_the_run_and_gets_the_cookie(): void
    {
        [$competition, $runner, $run, $original] = $this->race();
        $newPhone = (string) Str::uuid();

        $response = $this->scanFrom($runner, $newPhone, $this->checkpoint($competition, 1))->assertCreated();

        $this->assertSame($newPhone, $run->fresh()->device_token);
        // The phone already carries that token, so there is nothing to hand it.
        $this->assertNull($this->deviceCookieOf($response));

        // The phone that started the run is now the wrong one.
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 2))
            ->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
    }

    public function test_a_phone_without_any_cookie_is_bound_and_receives_one(): void
    {
        [$competition, $runner, $run] = $this->race();

        $response = $this->scanFrom($runner, null, $this->checkpoint($competition, 1))->assertCreated();

        $token = $this->deviceCookieOf($response);
        $this->assertNotNull($token);
        $this->assertSame($run->fresh()->device_token, $token);

        // And the next scan with that cookie works.
        $this->scanFrom($runner, $token, $this->checkpoint($competition, 2))->assertCreated();
    }

    public function test_after_the_first_scan_the_run_is_locked_to_that_phone(): void
    {
        [$competition, $runner, , $device] = $this->race();
        $this->scanFrom($runner, $device, $this->checkpoint($competition, 1))->assertCreated();

        $this->scanFrom($runner, (string) Str::uuid(), $this->checkpoint($competition, 2))
            ->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
        $this->scanFrom($runner, null, $this->checkpoint($competition, 2))
            ->assertUnprocessable()->assertJson(['code' => 'device_missing']);
    }

    public function test_a_manual_scan_added_by_an_organizer_does_not_lock_the_phone(): void
    {
        [$competition, $runner, $run] = $this->race();
        $this->organizer()->postJson("/en/administration/runs/{$run->id}/scans", [
            'checkpoint_id' => $this->checkpoint($competition, 1)->id,
            'note' => 'Dead phone, saw them there',
        ])->assertOk();

        $newPhone = (string) Str::uuid();
        $this->scanFrom($runner, $newPhone, $this->checkpoint($competition, 2))->assertCreated();

        $this->assertSame($newPhone, $run->fresh()->device_token);
    }

    public function test_a_rejected_scan_does_not_bind_the_phone(): void
    {
        [$competition, $runner, $run, $original] = $this->race();

        // Out of order for a sequential race: refused, so the stranger phone must not take the run over.
        $this->scanFrom($runner, (string) Str::uuid(), $this->checkpoint($competition, 3))->assertUnprocessable();

        $this->assertSame($original, $run->fresh()->device_token);
    }

    public function test_a_resent_duplicate_never_hands_another_phone_the_runs_token(): void
    {
        [$competition, $runner, , $original] = $this->race();
        $clientId = (string) Str::uuid();
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 1), ['client_id' => $clientId])->assertCreated();

        $response = $this->scanFrom($runner, null, $this->checkpoint($competition, 1), ['client_id' => $clientId])
            ->assertOk()->assertJson(['duplicate' => true]);

        $this->assertNull($this->deviceCookieOf($response));
    }

    public function test_an_organizer_reset_lets_the_next_phone_take_over_after_scans_were_made(): void
    {
        [$competition, $runner, $run, $original] = $this->race();
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 1))->assertCreated();

        $this->organizer()->postJson("/en/administration/runs/{$run->id}/reset-device", ['note' => 'Kid switched to dad\'s phone'])->assertOk();

        $this->assertNull($run->fresh()->device_token);
        $this->assertDatabaseHas('run_corrections', ['run_id' => $run->id, 'action' => 'reset_device', 'user_id' => $this->organizer->id]);
        $this->assertSame(1, $run->scans()->count()); // scans are untouched

        $dadsPhone = (string) Str::uuid();
        $this->scanFrom($runner, $dadsPhone, $this->checkpoint($competition, 2))->assertCreated();
        $this->assertSame($dadsPhone, $run->fresh()->device_token);

        // The old phone is locked out again.
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 3))
            ->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
    }

    public function test_scans_queued_on_the_old_phone_upload_with_their_original_time_after_a_reset(): void
    {
        // Free order: in a sequential race CP3 could not have been found before CP2, which was scanned just now.
        [$competition, $runner, $run, $original] = $this->race(state: ['type' => 'free_order']);
        $run->update(['started_at' => now()->subHour()]);
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 1))->assertCreated();

        $this->organizer()->postJson("/en/administration/runs/{$run->id}/reset-device", ['note' => 'New phone'])->assertOk();
        $newPhone = (string) Str::uuid();
        $this->scanFrom($runner, $newPhone, $this->checkpoint($competition, 2))->assertCreated();

        // Later the organizer resets again and the old phone's queued scan finally uploads.
        $this->organizer()->postJson("/en/administration/runs/{$run->id}/reset-device", ['note' => 'Back on the first phone'])->assertOk();
        $madeAt = now()->subMinutes(20)->startOfSecond();
        $this->scanFrom($runner, $original, $this->checkpoint($competition, 3), ['scanned_at' => $madeAt->toIso8601String(), 'client_id' => (string) Str::uuid()])
            ->assertCreated();

        $this->assertTrue($run->scans()->where('checkpoint_id', $this->checkpoint($competition, 3)->id)->firstOrFail()->scanned_at->equalTo($madeAt));
    }

    public function test_only_organizers_can_reset_and_a_reason_is_required(): void
    {
        [, $runner, $run, $original] = $this->race();

        $this->actingAs($runner)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/reset-device", ['note' => 'Let me in'])->assertForbidden();
        $this->organizer()->postJson("/en/administration/runs/{$run->id}/reset-device", [])->assertUnprocessable();

        $this->assertSame($original, $run->fresh()->device_token);
    }

    public function test_a_run_in_a_race_that_has_not_started_cannot_be_reset(): void
    {
        $competition = $this->competition(status: 'active');
        $run = Run::factory()->create(['competition_id' => $competition->id, 'user_id' => $this->registered($competition)->id]);

        $this->organizer()->postJson("/en/administration/runs/{$run->id}/reset-device", ['note' => 'Too early'])->assertUnprocessable();

        $this->assertNotNull($run->fresh()->device_token);
    }
}
