<?php

namespace Tests\Feature\Race;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class ProgressAndRevealTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_progress_is_empty_before_the_runner_starts(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);

        $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")
            ->assertOk()->assertJson(['run' => null, 'checkpoints' => []]);
    }

    public function test_sequential_progress_hides_clues_that_are_not_unlocked_yet(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);

        $body = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->assertOk()->json();

        // Nothing scanned: only checkpoint 1 is unlocked; later names, clues and coordinates never leave the server.
        $this->assertSame('Clue 1', $body['checkpoints'][0]['clue']);
        $this->assertNull($body['checkpoints'][1]['clue']);
        $this->assertNull($body['checkpoints'][1]['name']);
        $this->assertNull($body['checkpoints'][1]['lat']);
        $this->assertNull($body['checkpoints'][2]['lon']);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])->assertCreated();

        $body = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json();
        $this->assertSame('Clue 2', $body['checkpoints'][1]['clue']);
        $this->assertNull($body['checkpoints'][2]['clue']);
        $this->assertSame(10, $body['score']);
    }

    public function test_free_order_shows_everything_after_the_start(): void
    {
        $competition = $this->competition(['type' => 'free_order']);
        $user = $this->registered($competition);
        $this->startRun($user, $competition);

        $body = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json();

        foreach ($body['checkpoints'] as $cp) {
            $this->assertNotNull($cp['clue']);
            $this->assertNotNull($cp['lat']);
        }
    }

    public function test_location_on_request_is_hidden_until_revealed_and_costs_points(): void
    {
        $competition = $this->competition(['location_visibility' => 'on_request', 'location_penalty_percent' => 40]);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        $first = $this->checkpoint($competition, 1);

        $cp = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0');
        $this->assertSame('Clue 1', $cp['clue']);
        $this->assertNull($cp['lat']);
        $this->assertTrue($cp['location_hidden']);
        $this->assertSame(4, $cp['location_penalty']); // 40% of the checkpoint's 10 points

        $this->actingAs($user)->postJson("/en/checkpoints/{$first->id}/reveal-location")
            ->assertOk()->assertJson(['lat' => $first->lat, 'lon' => $first->lon]);
        $this->actingAs($user)->postJson("/en/checkpoints/{$first->id}/reveal-location")->assertOk(); // idempotent
        $this->assertSame(1, $user->runs()->first()->locationReveals()->count());

        $this->assertSame($first->lat, $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0.lat'));

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', ['token' => $first->qr_token])
            ->assertCreated()->assertJson(['points_awarded' => 6]);
    }

    public function test_hint_is_hidden_until_revealed_and_costs_points(): void
    {
        $competition = $this->competition(['hint_penalty_percent' => 30]);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        $first = $this->checkpoint($competition, 1);
        $first->update(['hint' => 'Look behind the bench']);

        $cp = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0');
        $this->assertNull($cp['hint']);
        $this->assertTrue($cp['hint_available']);
        $this->assertSame(3, $cp['hint_penalty']); // 30% of the checkpoint's 10 points
        $this->assertStringNotContainsString('behind the bench', json_encode($cp));

        $this->actingAs($user)->postJson("/en/checkpoints/{$first->id}/reveal-hint")->assertOk()->assertJson(['hint' => 'Look behind the bench']);
        $this->actingAs($user)->postJson("/en/checkpoints/{$first->id}/reveal-hint")->assertOk(); // idempotent
        $this->assertSame(1, $user->runs()->first()->hintReveals()->count());

        $cp = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0');
        $this->assertSame('Look behind the bench', $cp['hint']);
        $this->assertFalse($cp['hint_available']);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', ['token' => $first->qr_token])
            ->assertCreated()->assertJson(['points_awarded' => 7]);
    }

    public function test_hint_reveal_guards(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $this->startRun($user, $competition);

        $this->actingAs($user)->postJson("/en/checkpoints/{$this->checkpoint($competition, 1)->id}/reveal-hint")
            ->assertUnprocessable()->assertJson(['code' => 'no_hint']);

        $later = $this->checkpoint($competition, 3);
        $later->update(['hint' => 'x']);
        $this->actingAs($user)->postJson("/en/checkpoints/{$later->id}/reveal-hint")
            ->assertUnprocessable()->assertJson(['code' => 'clue_not_unlocked']);
    }

    public function test_never_shown_locations_stay_hidden_even_after_the_scan_and_cannot_be_bought(): void
    {
        $competition = $this->competition(['location_visibility' => 'never']);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        $first = $this->checkpoint($competition, 1);

        $cp = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0');
        $this->assertSame('Clue 1', $cp['clue']);
        $this->assertNull($cp['lat']);
        $this->assertFalse($cp['location_hidden']); // nothing to pay for, so no button
        $this->assertSame(0, $cp['location_penalty']);

        $this->actingAs($user)->postJson("/en/checkpoints/{$first->id}/reveal-location")
            ->assertUnprocessable()->assertJson(['code' => 'location_never_shown']);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()->postJson('/en/scans', ['token' => $first->qr_token])
            ->assertCreated()->assertJson(['points_awarded' => 10]);
        $this->assertNull($this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->json('checkpoints.0.lat'));
    }

    public function test_reveal_guards(): void
    {
        $visible = $this->competition();
        $onRequest = $this->competition(['location_visibility' => 'on_request']);
        $user = $this->registered($visible);
        $this->registered($onRequest, $user);
        $this->startRun($user, $visible);

        // Locations already visible in this competition.
        $this->actingAs($user)->postJson("/en/checkpoints/{$this->checkpoint($visible, 1)->id}/reveal-location")
            ->assertUnprocessable()->assertJson(['code' => 'location_always_visible']);

        // Run not started yet.
        $this->actingAs($user)->postJson("/en/checkpoints/{$this->checkpoint($onRequest, 1)->id}/reveal-location")
            ->assertUnprocessable()->assertJson(['code' => 'run_not_started']);

        // Later checkpoint not unlocked yet (sequential).
        $this->startRun($user, $onRequest);
        $this->actingAs($user)->postJson("/en/checkpoints/{$this->checkpoint($onRequest, 3)->id}/reveal-location")
            ->assertUnprocessable()->assertJson(['code' => 'clue_not_unlocked']);
    }

    public function test_ranking_orders_by_score_then_checkpoints_then_time_and_exposes_names_only(): void
    {
        $competition = $this->competition(['type' => 'free_order']);
        $slow = $this->registered($competition);
        $fast = $this->registered($competition);
        $none = $this->registered($competition);
        $viewer = $this->registered($competition);

        foreach ([[$slow, 20], [$fast, 20], [$none, 0]] as [$user, $minutes]) {
            $device = $this->startRun($user, $competition);
            $run = $user->runs()->first();
            $run->update(['started_at' => now()->subMinutes(30)]);
            if ($minutes) {
                foreach ([1, 2] as $order) {
                    $run->scans()->create([
                        'checkpoint_id' => $this->checkpoint($competition, $order)->id,
                        'scanned_at' => $run->started_at->copy()->addMinutes($user->is($fast) ? 5 : 20),
                        'points_awarded' => 10,
                    ]);
                }
            }
        }

        $rows = $this->actingAs($viewer)->getJson("/en/competitions/{$competition->id}/ranking")->assertOk()->json('ranking');

        $this->assertSame([$fast->id, $slow->id, $none->id], array_column($rows, 'user_id'));
        $this->assertSame([1, 2, 3], array_column($rows, 'rank'));
        $this->assertArrayNotHasKey('email', $rows[0]);
        $this->assertArrayNotHasKey('phone', $rows[0]);
    }

    public function test_a_manual_scan_out_of_order_does_not_unlock_the_clue_after_the_missing_checkpoint(): void
    {
        $competition = $this->competition(checkpoints: 4);
        $user = $this->registered($competition);
        $this->startRun($user, $competition);
        $run = $user->runs()->firstOrFail();

        // An organizer saw the runner at CP3 (dead phone). CP1 and CP2 are still open.
        $this->actingAs(\App\Models\User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/scans", ['checkpoint_id' => $this->checkpoint($competition, 3)->id, 'note' => 'Seen at CP3'])
            ->assertOk();

        $body = $this->actingAs($user)->getJson("/en/competitions/{$competition->id}/progress")->assertOk()->json();

        $this->assertSame('Clue 1', $body['checkpoints'][0]['clue']); // the next target
        $this->assertNull($body['checkpoints'][1]['clue']);           // not yet: CP1 comes first
        $this->assertTrue($body['checkpoints'][2]['unlocked']);       // scanned
        $this->assertNull($body['checkpoints'][3]['clue']);

        // The same rule guards paid reveals.
        $this->checkpoint($competition, 2)->update(['hint' => 'Look under the bench']);
        $this->actingAs($user)->postJson("/en/checkpoints/{$this->checkpoint($competition, 2)->id}/reveal-hint")
            ->assertUnprocessable()->assertJson(['code' => 'clue_not_unlocked']);
    }
}
