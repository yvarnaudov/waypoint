<?php

namespace Tests\Feature\Administration;

use App\Enums\CompetitionStatus;
use App\Events\CompetitorsChanged;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class CompetitionAdminTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private function organizer(): static
    {
        return $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Spring cup',
            'description' => 'Find them all',
            'date' => '2026-12-01T10:00:00+02:00',
            'type' => 'sequential',
            'start_mode' => 'per_runner',
            'time_limit_minutes' => null,
            'location_visibility' => 'with_clue',
            'location_penalty_percent' => 50,
            'registration_closes_at' => null,
            'checkpoints' => [
                ['name' => 'Old oak', 'description' => 'Big tree', 'lat' => 42.1, 'lon' => 25.2, 'points' => 10],
                ['name' => 'Bridge', 'description' => null, 'lat' => 42.2, 'lon' => 25.3],
            ],
        ], $overrides);
    }

    private function course(Competition $competition): array
    {
        return $competition->checkpoints()->get()->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'description' => $c->description, 'lat' => $c->lat, 'lon' => $c->lon, 'points' => $c->points,
        ])->all();
    }

    public function test_only_organizers_with_a_confirmed_password_can_enter(): void
    {
        $this->get('/en/administration/competitions')->assertRedirect('/en/login');
    }

    public function test_competitors_are_refused(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->get('/en/administration/competitions')->assertForbidden();
    }

    public function test_organizers_must_confirm_their_password_first(): void
    {
        $this->actingAs(User::factory()->organizer()->create())->get('/en/administration/competitions')->assertRedirect('/en/confirm-password');
    }

    public function test_list_is_searchable_and_paginated_with_counts(): void
    {
        $this->competition(['name' => 'Forest run']);
        $this->competition(['name' => 'City dash']);

        $this->organizer()->get('/en/administration/competitions?search=forest')->assertInertia(fn (Assert $p) => $p
            ->component('administration/competitions/Index')
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Forest run')
            ->where('competitions.data.0.checkpoints_count', 3));

        $this->organizer()->get('/en/administration/competitions?page=0')->assertSessionHasErrors('page');
    }

    public function test_create_stores_a_draft_with_ordered_checkpoints_and_opaque_qr_tokens(): void
    {
        $response = $this->organizer()->post('/en/administration/competitions', $this->payload());

        $competition = Competition::firstOrFail();
        $response->assertRedirect("/en/administration/competitions/{$competition->id}/edit");
        $this->assertSame(CompetitionStatus::Inactive, $competition->status);
        $this->assertSame(['Old oak', 'Bridge'], $competition->checkpoints->pluck('name')->all());
        $this->assertSame([1, 2], $competition->checkpoints->pluck('order')->all());
        $this->assertSame([10, 10], $competition->checkpoints->pluck('points')->all());
        foreach ($competition->checkpoints as $checkpoint) {
            $this->assertSame(40, strlen($checkpoint->qr_token));
        }
        $this->assertCount(2, $competition->checkpoints->pluck('qr_token')->unique());
    }

    public function test_dates_with_an_offset_are_converted_not_truncated(): void
    {
        $this->organizer()->post('/en/administration/competitions', $this->payload([
            'date' => '2026-12-01T10:00:00+02:00',
            'registration_closes_at' => '2026-12-01T09:00:00+02:00',
        ]));

        $competition = Competition::firstOrFail();
        $this->assertSame('2026-12-01 08:00:00', $competition->date->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 07:00:00', $competition->registration_closes_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_validation_rules(): void
    {
        $bad = fn (array $o) => $this->organizer()->postJson('/en/administration/competitions', $this->payload($o));

        $bad(['name' => ''])->assertJsonValidationErrors('name');
        $bad(['name' => str_repeat('a', 256)])->assertJsonValidationErrors('name');
        $bad(['description' => str_repeat('a', 2501)])->assertJsonValidationErrors('description');
        $bad(['date' => 'tomorrow-ish'])->assertJsonValidationErrors('date');
        $bad(['type' => 'relay'])->assertJsonValidationErrors('type');
        $bad(['start_mode' => 'x'])->assertJsonValidationErrors('start_mode');
        $bad(['time_limit_minutes' => 0])->assertJsonValidationErrors('time_limit_minutes');
        $bad(['time_limit_minutes' => 1441])->assertJsonValidationErrors('time_limit_minutes');
        $bad(['location_visibility' => 'x'])->assertJsonValidationErrors('location_visibility');
        $bad(['location_penalty_percent' => -1])->assertJsonValidationErrors('location_penalty_percent');
        $bad(['location_penalty_percent' => 101])->assertJsonValidationErrors('location_penalty_percent');
        $bad(['hint_penalty_percent' => 101])->assertJsonValidationErrors('hint_penalty_percent');
        $bad(['registration_closes_at' => '2027-01-01T00:00:00Z'])->assertJsonValidationErrors('registration_closes_at');
        $bad(['checkpoints' => [['name' => 'x', 'lat' => 91, 'lon' => 0]]])->assertJsonValidationErrors('checkpoints.0.lat');
        $bad(['checkpoints' => [['name' => 'x', 'lat' => 0, 'lon' => 181]]])->assertJsonValidationErrors('checkpoints.0.lon');
        $bad(['checkpoints' => [['name' => '', 'lat' => 0, 'lon' => 0]]])->assertJsonValidationErrors('checkpoints.0.name');
        $bad(['checkpoints' => [['name' => 'x', 'lat' => 0, 'lon' => 0, 'points' => -5]]])->assertJsonValidationErrors('checkpoints.0.points');
        $bad(['checkpoints' => [['name' => 'x', 'lat' => 'north', 'lon' => 0]]])->assertJsonValidationErrors('checkpoints.0.lat');
        $bad(['checkpoints' => array_fill(0, 101, ['name' => 'x', 'lat' => 0, 'lon' => 0])])->assertJsonValidationErrors('checkpoints');

        $this->assertSame(0, Competition::count());
    }

    public function test_update_edits_checkpoints_in_place_keeping_ids_and_qr_codes(): void
    {
        $competition = $this->competition(status: 'inactive');
        [$a, $b, $c] = $competition->checkpoints()->get()->all();
        $tokens = [$a->id => $a->qr_token, $c->id => $c->qr_token];

        $this->organizer()->put("/en/administration/competitions/{$competition->id}", $this->payload([
            'checkpoints' => [
                ['id' => $c->id, 'name' => 'C renamed', 'lat' => 1, 'lon' => 2],          // moved to first
                ['id' => $a->id, 'name' => 'A', 'description' => 'new clue', 'lat' => 3, 'lon' => 4, 'points' => 25],
                ['name' => 'Brand new', 'lat' => 5, 'lon' => 6],                          // b is removed
            ],
        ]))->assertRedirect();

        $fresh = $competition->checkpoints()->get();
        $this->assertSame(['C renamed', 'A', 'Brand new'], $fresh->pluck('name')->all());
        $this->assertSame([1, 2, 3], $fresh->pluck('order')->all());
        $this->assertSame($c->id, $fresh[0]->id);
        $this->assertSame($a->id, $fresh[1]->id);
        $this->assertSame($tokens[$c->id], $fresh[0]->qr_token);
        $this->assertSame($tokens[$a->id], $fresh[1]->qr_token);
        $this->assertSame(25, $fresh[1]->points);
        $this->assertNull($b->fresh());
    }

    public function test_update_without_checkpoints_leaves_the_course_alone(): void
    {
        $competition = $this->competition(status: 'inactive');
        $payload = $this->payload();
        unset($payload['checkpoints']);

        $this->organizer()->put("/en/administration/competitions/{$competition->id}", $payload)->assertRedirect();

        $this->assertSame(3, $competition->checkpoints()->count());
        $this->assertSame('Spring cup', $competition->fresh()->name);
    }

    public function test_a_checkpoint_id_from_another_competition_is_rejected(): void
    {
        $competition = $this->competition(status: 'inactive');
        $foreign = $this->checkpoint($this->competition(), 1);

        $this->organizer()->putJson("/en/administration/competitions/{$competition->id}", $this->payload([
            'checkpoints' => [['id' => $foreign->id, 'name' => 'stolen', 'lat' => 0, 'lon' => 0]],
        ]))->assertJsonValidationErrors('checkpoints.0.id');

        $this->assertSame('CP1', $foreign->fresh()->name);
    }

    public function test_a_started_competition_keeps_its_rules_and_course(): void
    {
        $competition = $this->competition();
        $course = $this->course($competition);
        $put = fn (array $o) => $this->organizer()->putJson("/en/administration/competitions/{$competition->id}", $this->payload($o));

        $put(['type' => 'free_order', 'checkpoints' => $course])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $put(['time_limit_minutes' => 30, 'checkpoints' => $course])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $put(['checkpoints' => array_reverse($course)])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $put(['checkpoints' => array_slice($course, 0, 2)])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $put(['checkpoints' => [...$course, ['name' => 'late', 'lat' => 0, 'lon' => 0]]])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $changed = $course;
        $changed[0]['points'] = 99;
        $put(['checkpoints' => $changed])->assertUnprocessable()->assertJson(['code' => 'competition_locked']);

        $this->assertSame(3, $competition->checkpoints()->count());
        $this->assertSame('sequential', $competition->fresh()->type->value);
    }

    public function test_a_started_competition_still_allows_cosmetic_fixes(): void
    {
        $competition = $this->competition();
        $course = $this->course($competition);
        $course[0]['name'] = 'Typo fixed';
        $course[0]['description'] = 'Better clue';

        $this->organizer()->putJson("/en/administration/competitions/{$competition->id}", $this->payload([
            'name' => 'Renamed', 'checkpoints' => $course,
        ]))->assertRedirect();

        $this->assertSame('Renamed', $competition->fresh()->name);
        $this->assertSame('Typo fixed', $competition->checkpoints()->first()->name);
    }

    public function test_edit_page_lists_course_and_runners(): void
    {
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $this->startRun($runner, $competition);
        $idle = $this->registered($competition);

        $this->organizer()->get("/en/administration/competitions/{$competition->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->component('administration/competitions/Edit')
            ->has('checkpoints', 3)
            ->missing('checkpoints.0.qr_token')
            ->has('competitors', 2)
            ->where('competitors', fn ($rows) => collect($rows)->firstWhere('id', $runner->id)['has_run'] === true
                && collect($rows)->firstWhere('id', $idle->id)['has_run'] === false));
    }

    public function test_delete_is_soft_and_refused_for_live_races(): void
    {
        $draft = $this->competition(status: 'inactive');
        $live = $this->competition();

        $this->organizer()->deleteJson("/en/administration/competitions/{$live->id}")->assertUnprocessable()->assertJson(['code' => 'competition_locked']);
        $this->organizer()->delete("/en/administration/competitions/{$draft->id}")->assertRedirect('/en/administration/competitions');

        $this->assertSoftDeleted($draft);
        $this->assertNotSoftDeleted($live);
    }

    public function test_the_list_filters_by_status_and_counts_each_status_within_the_search(): void
    {
        $this->competition(['name' => 'Forest live'], status: 'started');
        $this->competition(['name' => 'Forest draft'], status: 'inactive');
        $this->competition(['name' => 'City draft'], status: 'inactive');

        $this->organizer()->get('/en/administration/competitions?status=inactive')->assertInertia(fn (Assert $p) => $p
            ->where('status', 'inactive')
            ->has('competitions.data', 2)
            ->where('counts', ['started' => 1, 'inactive' => 2]));

        $this->organizer()->get('/en/administration/competitions?status=inactive&search=Forest')->assertInertia(fn (Assert $p) => $p
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Forest draft')
            ->where('counts', ['started' => 1, 'inactive' => 1]));

        $this->organizer()->get('/en/administration/competitions?status=bogus')->assertSessionHasErrors('status');
    }

    public function test_organizers_add_and_remove_runners_even_when_the_race_is_live(): void
    {
        $competition = $this->competition();
        $user = User::factory()->create();
        Event::fake([CompetitorsChanged::class]);

        $this->organizer()->postJson("/en/administration/competitions/{$competition->id}/competitors", ['user_id' => $user->id])->assertRedirect();
        $this->organizer()->postJson("/en/administration/competitions/{$competition->id}/competitors", ['user_id' => $user->id])->assertRedirect();
        $this->assertSame(1, $competition->competitors()->count());
        Event::assertDispatchedTimes(CompetitorsChanged::class, 1);

        $this->organizer()->deleteJson("/en/administration/competitions/{$competition->id}/competitors/{$user->id}")->assertRedirect();
        $this->assertSame(0, $competition->competitors()->count());
        Event::assertDispatchedTimes(CompetitorsChanged::class, 2);
    }

    public function test_runner_guards(): void
    {
        $competition = $this->competition();
        $runner = $this->registered($competition);
        $this->startRun($runner, $competition);
        $finished = $this->competition(status: 'finished');

        $this->organizer()->deleteJson("/en/administration/competitions/{$competition->id}/competitors/{$runner->id}")
            ->assertUnprocessable()->assertJson(['code' => 'runner_has_started']);
        $this->organizer()->postJson("/en/administration/competitions/{$finished->id}/competitors", ['user_id' => User::factory()->create()->id])
            ->assertUnprocessable()->assertJson(['code' => 'registration_closed']);
        $this->organizer()->postJson("/en/administration/competitions/{$competition->id}/competitors", ['user_id' => fake()->uuid()])
            ->assertJsonValidationErrors('user_id');
        $this->organizer()->postJson("/en/administration/competitions/{$competition->id}/competitors", [])->assertJsonValidationErrors('user_id');
    }

    public function test_qr_sheet_has_one_scannable_card_per_checkpoint_in_order(): void
    {
        $competition = $this->competition(['name' => 'Spring cup']);

        $this->organizer()->getJson("/en/administration/competitions/{$competition->id}/qr-sheet")
            ->assertOk()
            ->assertJsonPath('competition.name', 'Spring cup')
            ->assertJsonCount(3, 'cards')
            ->assertJsonPath('cards.0.order', 1)
            ->assertJsonPath('cards.2.name', 'CP3')
            ->assertJson(fn ($json) => $json->where('cards.0.qr', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml'))->etc());
    }

    public function test_qr_sheet_is_for_organizers_only(): void
    {
        $competition = $this->competition();

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->getJson("/en/administration/competitions/{$competition->id}/qr-sheet")->assertForbidden();
    }

    public function test_user_search_needs_two_characters_and_returns_at_most_ten(): void
    {
        User::factory()->count(12)->create(['name' => 'Kid Runner']);
        User::factory()->create(['name' => 'Someone Else']);

        $this->organizer()->getJson('/en/administration/users/search?q=k')->assertJsonValidationErrors('q');
        $this->organizer()->getJson('/en/administration/users/search')->assertJsonValidationErrors('q');
        $this->organizer()->getJson('/en/administration/users/search?q=Kid')->assertOk()->assertJsonCount(10)
            ->assertJsonMissingPath('0.phone')->assertJsonMissingPath('0.password');
    }

    public function test_copying_a_competition_clones_settings_and_course_but_nothing_else(): void
    {
        $source = $this->competition(['geofence_meters' => 40, 'type' => 'free_order'], 3, 'started');
        $runner = $this->registered($source);
        $this->startRun($runner, $source);
        $source->update(['status' => CompetitionStatus::Finished]);

        $response = $this->organizer()->post("/en/administration/competitions/{$source->id}/copy");

        $copy = Competition::where('id', '!=', $source->id)->firstOrFail();
        $response->assertRedirect("/en/administration/competitions/{$copy->id}/edit");

        $this->assertSame(CompetitionStatus::Inactive, $copy->status);
        $this->assertSame($source->name.' (copy)', $copy->name);
        $this->assertSame(40, $copy->geofence_meters);
        $this->assertSame($source->type, $copy->type);
        $this->assertNull($copy->started_at);
        $this->assertSame(0, $copy->competitors()->count());
        $this->assertSame(0, $copy->runs()->count());

        $mine = $source->checkpoints()->get();
        $theirs = $copy->checkpoints()->get();
        $this->assertCount(3, $theirs);
        $this->assertSame($mine->pluck('name')->all(), $theirs->pluck('name')->all());
        $this->assertSame($mine->pluck('lat')->all(), $theirs->pluck('lat')->all());
        $this->assertEmpty($mine->pluck('id')->intersect($theirs->pluck('id')));
        $this->assertEmpty($mine->pluck('qr_token')->intersect($theirs->pluck('qr_token')));
        $this->assertSame(3, $source->checkpoints()->count());
    }

    public function test_only_organizers_can_copy_a_competition(): void
    {
        $source = $this->competition();

        $this->actingAs(User::factory()->create())->post("/en/administration/competitions/{$source->id}/copy")->assertForbidden();

        $this->assertSame(1, Competition::count());
    }
}
