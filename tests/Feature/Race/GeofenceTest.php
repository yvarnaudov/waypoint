<?php

namespace Tests\Feature\Race;

use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class GeofenceTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private const LAT = 42.7000;
    private const LON = 23.3000;
    /** Degrees of latitude per meter (about 111.2 km per degree). */
    private const PER_METER = 1 / 111_195;

    /** @return array{0: Competition, 1: User, 2: Run, 3: string} */
    private function race(?int $geofence, array $state = [], int $checkpoints = 2): array
    {
        $competition = $this->competition(['geofence_meters' => $geofence, ...$state], $checkpoints);
        $competition->checkpoints()->update(['lat' => self::LAT, 'lon' => self::LON]);
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);

        return [$competition, $runner, $runner->runs()->firstOrFail(), $device];
    }

    /** A position `$meters` north of the checkpoint. */
    private function at(float $meters, ?float $accuracy = null): array
    {
        return array_filter(['lat' => self::LAT + $meters * self::PER_METER, 'lon' => self::LON, 'accuracy' => $accuracy], fn ($v) => $v !== null);
    }

    private function scan(User $user, string $device, $checkpoint, array $extra = [])
    {
        return $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $checkpoint->qr_token, ...$extra]);
    }

    public function test_without_a_geofence_no_location_is_needed_and_none_is_stored(): void
    {
        [$competition, $runner, $run, $device] = $this->race(null);

        $this->scan($runner, $device, $this->checkpoint($competition, 1))->assertCreated();

        $this->assertNull($run->scans()->first()->distance_m);
    }

    public function test_a_scan_near_the_checkpoint_is_accepted_and_records_the_distance(): void
    {
        [$competition, $runner, $run, $device] = $this->race(50);

        $this->scan($runner, $device, $this->checkpoint($competition, 1), $this->at(20))->assertCreated();

        $this->assertEqualsWithDelta(20, $run->scans()->first()->distance_m, 1);
    }

    public function test_a_scan_far_from_the_checkpoint_is_refused_with_the_distance(): void
    {
        [$competition, $runner, $run, $device] = $this->race(50);

        $response = $this->scan($runner, $device, $this->checkpoint($competition, 1), $this->at(300))
            ->assertUnprocessable()
            ->assertJson(['code' => 'too_far_from_checkpoint', 'radius_m' => 50]);

        $this->assertEqualsWithDelta(300, $response->json('distance_m'), 1);
        $this->assertStringContainsString('300', $response->json('message'));
        $this->assertSame(0, $run->scans()->count());
    }

    public function test_a_geofenced_scan_without_a_location_is_refused(): void
    {
        [$competition, $runner, , $device] = $this->race(50);

        $this->scan($runner, $device, $this->checkpoint($competition, 1))->assertUnprocessable()->assertJson(['code' => 'location_required']);
    }

    public function test_the_phones_own_accuracy_is_given_as_benefit_of_the_doubt(): void
    {
        [$competition, $runner, $run, $device] = $this->race(50);
        $cp = $this->checkpoint($competition, 1);

        // 80 m away with a 10 m error circle: nearest it could be is 70 m, still outside 50.
        $this->scan($runner, $device, $cp, $this->at(80, 10))->assertUnprocessable()->assertJson(['code' => 'too_far_from_checkpoint']);
        // 80 m away but the phone says it could be 40 m off (trees, canyon): it might really be at 40 m, inside 50.
        $this->scan($runner, $device, $cp, $this->at(80, 40))->assertCreated();

        $this->assertSame(1, $run->scans()->count());
    }

    public function test_the_allowance_is_capped_so_a_phone_cannot_claim_a_huge_error_to_get_in(): void
    {
        [$competition, $runner, , $device] = $this->race(50);

        // Claiming a 5 km error from 400 m away: only the first 100 m are forgiven, leaving 300 m, outside 50.
        $this->scan($runner, $device, $this->checkpoint($competition, 1), $this->at(400, 5000))
            ->assertUnprocessable()->assertJson(['code' => 'too_far_from_checkpoint']);
    }

    public function test_coordinates_are_never_stored(): void
    {
        foreach (['lat', 'lon', 'latitude', 'longitude', 'accuracy', 'position', 'location'] as $column) {
            $this->assertFalse(Schema::hasColumn('scans', $column), "scans.{$column} would store a child's location");
            $this->assertFalse(Schema::hasColumn('runs', $column), "runs.{$column} would store a child's location");
        }
    }

    public function test_resending_a_scan_returns_the_original_even_without_a_location(): void
    {
        [$competition, $runner, $run, $device] = $this->race(50);
        $cp = $this->checkpoint($competition, 1);
        $id = (string) Str::uuid();

        $this->scan($runner, $device, $cp, ['client_id' => $id, ...$this->at(10)])->assertCreated();
        $this->scan($runner, $device, $cp, ['client_id' => $id])->assertOk()->assertJson(['duplicate' => true]);

        $this->assertSame(1, $run->scans()->count());
    }

    public function test_a_queued_offline_scan_is_checked_with_the_location_it_carried(): void
    {
        [$competition, $runner, $run, $device] = $this->race(50);
        $run->update(['started_at' => now()->subHour()]);
        $at = now()->subMinutes(20)->toIso8601String();

        $this->scan($runner, $device, $this->checkpoint($competition, 1), ['scanned_at' => $at, 'client_id' => (string) Str::uuid(), ...$this->at(500)])
            ->assertUnprocessable()->assertJson(['code' => 'too_far_from_checkpoint']);
        $this->scan($runner, $device, $this->checkpoint($competition, 1), ['scanned_at' => $at, 'client_id' => (string) Str::uuid(), ...$this->at(15)])
            ->assertCreated();

        $this->assertTrue($run->scans()->first()->offline);
    }

    public function test_the_geofence_runs_after_the_other_checks(): void
    {
        [$competition, $runner, , $device] = $this->race(50);
        $this->scan($runner, $device, $this->checkpoint($competition, 1), $this->at(15))->assertCreated(); // locks the run to this phone

        // Wrong device is reported as such, not as "too far".
        $this->scan($runner, 'another-phone', $this->checkpoint($competition, 2), $this->at(900))->assertUnprocessable()->assertJson(['code' => 'device_mismatch']);
    }

    public function test_organizers_correcting_a_run_are_not_subject_to_the_geofence(): void
    {
        [$competition, , $run] = $this->race(50);

        $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 1)->id, 'note' => 'Marshal saw them there'])
            ->assertOk();

        $this->assertNull($run->scans()->first()->distance_m);
    }

    public function test_location_input_validation(): void
    {
        [$competition, $runner, , $device] = $this->race(50);
        $cp = $this->checkpoint($competition, 1);

        $this->scan($runner, $device, $cp, ['lat' => 42.7])->assertJsonValidationErrors('lon');
        $this->scan($runner, $device, $cp, ['lon' => 23.3])->assertJsonValidationErrors('lat');
        $this->scan($runner, $device, $cp, ['lat' => 91, 'lon' => 23.3])->assertJsonValidationErrors('lat');
        $this->scan($runner, $device, $cp, ['lat' => 42.7, 'lon' => 181])->assertJsonValidationErrors('lon');
        $this->scan($runner, $device, $cp, ['lat' => 'north', 'lon' => 23.3])->assertJsonValidationErrors('lat');
        $this->scan($runner, $device, $cp, ['lat' => 42.7, 'lon' => 23.3, 'accuracy' => -1])->assertJsonValidationErrors('accuracy');
    }

    public function test_the_preview_tells_the_phone_whether_to_fetch_its_location(): void
    {
        [$competition, $runner] = $this->race(75);

        $this->actingAs($runner)->getJson('/en/scans/'.$this->checkpoint($competition, 1)->qr_token)->assertOk()->assertJson(['geofence_meters' => 75]);
    }

    public function test_distance_is_visible_to_race_control(): void
    {
        [$competition, $runner, , $device] = $this->race(50);
        $this->scan($runner, $device, $this->checkpoint($competition, 1), $this->at(33))->assertCreated();

        $rows = $this->actingAs($runner)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');

        $this->assertEqualsWithDelta(33, $rows[0]['scans'][0]['distance_m'], 1);
    }
}
