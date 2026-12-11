<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class BrowseCompetitionsTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_tabs_list_competitions_by_status_and_flag_registration(): void
    {
        $live = $this->competition(['name' => 'Live race']);
        $open = $this->competition(['name' => 'Open race'], status: 'active');
        $this->competition(['name' => 'Draft race'], status: 'inactive');
        $this->competition(['name' => 'Old race'], status: 'finished');
        $me = $this->registered($live);

        $this->actingAs($me)->get('/en/competitions')->assertInertia(fn (Assert $p) => $p
            ->component('competitions/Index')
            ->where('tab', 'live')
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Live race')
            ->where('competitions.data.0.registered', true)
            ->where('competitions.data.0.checkpoints_count', 3));

        $this->actingAs($me)->get('/en/competitions?tab=open')->assertInertia(fn (Assert $p) => $p
            ->has('competitions.data', 1)
            ->where('competitions.data.0.name', 'Open race')
            ->where('competitions.data.0.registered', false));

        $this->actingAs($me)->get('/en/competitions?tab=past')->assertInertia(fn (Assert $p) => $p
            ->where('competitions.data.0.name', 'Old race'));
    }

    public function test_search_filters_by_name_or_description(): void
    {
        $this->competition(['name' => 'Forest run', 'description' => 'trees']);
        $this->competition(['name' => 'City dash', 'description' => 'streets']);

        $this->actingAs(User::factory()->create())->get('/en/competitions?search=streets')
            ->assertInertia(fn (Assert $p) => $p->has('competitions.data', 1)->where('competitions.data.0.name', 'City dash'));
    }

    public function test_query_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/en/competitions?tab=nope')->assertSessionHasErrors('tab');
        $this->actingAs($user)->get('/en/competitions?search='.str_repeat('a', 101))->assertSessionHasErrors('search');
        $this->actingAs($user)->get('/en/competitions?page=0')->assertSessionHasErrors('page');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/en/competitions')->assertRedirect('/en/login');
    }

    public function test_draft_competitions_are_hidden_from_competitors_but_visible_to_organizers(): void
    {
        $draft = $this->competition(status: 'inactive');

        $this->actingAs(User::factory()->create())->get("/en/competitions/{$draft->id}")->assertNotFound();
        $this->actingAs(User::factory()->organizer()->create())->get("/en/competitions/{$draft->id}")->assertOk();
    }

    public function test_detail_page_reports_registration_and_run(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $this->startRun($user, $competition);

        $this->actingAs($user)->get("/en/competitions/{$competition->id}")->assertInertia(fn (Assert $p) => $p
            ->component('competitions/Show')
            ->where('registered', true)
            ->where('canManage', false)
            ->whereNot('run', null)
            ->where('competition.id', $competition->id));
    }

    public function test_unknown_or_malformed_ids_are_404(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/en/competitions/'.fake()->uuid())->assertNotFound();
        // A non-UUID doesn't match any route, so the app's fallback sends the visitor home.
        $this->actingAs($user)->get('/en/competitions/not-a-uuid')->assertRedirect();
    }
}
