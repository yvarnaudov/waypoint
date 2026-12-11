<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class RankingCacheTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    /** How many queries read the runs table while `$fn` runs. */
    private function runQueries(callable $fn): int
    {
        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (preg_match('/from ["`]?runs["`]?/i', $query->sql)) {
                $count++;
            }
        });
        $fn();

        return $count;
    }

    public function test_the_ranking_is_built_once_and_shared_between_viewers(): void
    {
        $competition = $this->competition();
        $ann = $this->registered($competition, User::factory()->create(['name' => 'Ann']));
        $bob = $this->registered($competition, User::factory()->create(['name' => 'Bob']));
        $this->startRun($ann, $competition);
        $this->startRun($bob, $competition);

        $this->actingAs($ann)->getJson("/en/competitions/{$competition->id}/ranking")->assertOk();

        $queries = $this->runQueries(function () use ($competition, $ann, $bob) {
            // Served from the cache, and still personal: each viewer sees themselves marked.
            $forAnn = $this->actingAs($ann)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');
            $forBob = $this->actingAs($bob)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');

            $this->assertSame(['Ann' => true, 'Bob' => false], collect($forAnn)->pluck('is_me', 'name')->sortKeys()->all());
            $this->assertSame(['Ann' => false, 'Bob' => true], collect($forBob)->pluck('is_me', 'name')->sortKeys()->all());
        });

        $this->assertSame(0, $queries);
    }

    public function test_a_scan_shows_up_at_once(): void
    {
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $device = $this->startRun($runner, $competition);
        $ranking = fn () => $this->actingAs($runner)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking.0');

        $this->assertSame(0, $ranking()['checkpoints']);

        $this->actingAs($runner)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])->assertCreated();

        $this->assertSame(1, $ranking()['checkpoints']);
    }

    public function test_organizer_corrections_and_new_runners_show_up_at_once(): void
    {
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $this->startRun($runner, $competition);
        $run = $runner->runs()->firstOrFail();
        $organizer = User::factory()->organizer()->create();
        $ranking = fn () => $this->actingAs($runner)->getJson("/en/competitions/{$competition->id}/ranking")->json('ranking');

        $this->assertCount(1, $ranking());

        $this->actingAs($organizer)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->postJson("/en/administration/runs/{$run->id}/disqualify", ['reason' => 'Shortcut'])->assertOk();
        $this->assertTrue($ranking()[0]['dnf']);

        $this->startRun($this->registered($competition), $competition);
        $this->assertCount(2, $ranking());
    }

    public function test_renaming_a_checkpoint_shows_up_at_once(): void
    {
        $competition = $this->competition(checkpoints: 1, status: 'active');
        $organizer = User::factory()->organizer()->create();
        $checkpoint = $this->checkpoint($competition, 1);
        $ranking = fn () => $this->actingAs($organizer)->getJson("/en/competitions/{$competition->id}/ranking")->json('checkpoints.0.name');

        $this->assertSame('CP1', $ranking());

        $this->actingAs($organizer)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->put("/en/administration/competitions/{$competition->id}", [
                'name' => $competition->name, 'date' => $competition->date->toIso8601String(), 'type' => 'sequential',
                'start_mode' => 'per_runner', 'location_visibility' => 'with_clue', 'location_penalty_percent' => 50,
                'checkpoints' => [['id' => $checkpoint->id, 'name' => 'Old oak', 'lat' => $checkpoint->lat, 'lon' => $checkpoint->lon]],
            ])->assertSessionHasNoErrors();

        $this->assertSame('Old oak', $ranking());
    }
}
