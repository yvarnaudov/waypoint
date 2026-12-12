<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

/** Pages name a race's organization only where people could otherwise mix organizations up. */
class OrganizationNamesTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private const TOKEN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUV';

    private Organization $club;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.multi' => true]);
        $this->club = Organization::factory()->create(['name' => 'Club']);
    }

    public function test_people_in_several_organizations_see_whose_race_it_is(): void
    {
        $race = $this->competition(['organization_id' => $this->club->id, 'guest_token' => self::TOKEN], status: 'active');
        $runner = User::factory()->inOrganization($this->club)->create();
        $runner->organizations()->attach(Organization::factory()->create(['name' => 'School']), ['role' => Role::Organizer]);

        $this->actingAs($runner)->get('/en/competitions?tab=open')->assertInertia(fn (Assert $p) => $p
            ->where('competitions.data.0.organization', 'Club'));
        $this->actingAs($runner)->get("/en/competitions/{$race->id}")->assertInertia(fn (Assert $p) => $p
            ->where('competition.organization', 'Club'));
        $this->actingAs($runner)->get('/en/profile')->assertInertia(fn (Assert $p) => $p
            ->where('organizations', [
                ['id' => $this->club->id, 'name' => 'Club', 'role' => 'competitor'],
                ['id' => $runner->organizations->firstWhere('name', 'School')->id, 'name' => 'School', 'role' => 'organizer'],
            ]));
    }

    public function test_people_in_one_organization_see_no_organization_on_races(): void
    {
        $race = $this->competition(['organization_id' => $this->club->id], status: 'active');
        $runner = User::factory()->inOrganization($this->club)->create();

        $this->actingAs($runner)->get("/en/competitions/{$race->id}")->assertInertia(fn (Assert $p) => $p
            ->missing('competition.organization'));
    }

    public function test_the_join_page_says_which_organization_the_guest_is_joining(): void
    {
        $this->competition(['organization_id' => $this->club->id, 'guest_token' => self::TOKEN], status: 'active');

        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p->where('competition.organization', 'Club'));
    }

    public function test_the_join_and_race_pages_show_how_to_reach_the_organization(): void
    {
        $this->club->update(['contact_email' => 'info@club.bg', 'contact_phone' => '0888 123 456']);
        $race = $this->competition(['organization_id' => $this->club->id, 'guest_token' => self::TOKEN], status: 'active');
        $contact = ['email' => 'info@club.bg', 'phone' => '0888 123 456'];

        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p->where('competition.contact', $contact));
        $this->actingAs(User::factory()->inOrganization($this->club)->create())
            ->get("/en/competitions/{$race->id}")->assertInertia(fn (Assert $p) => $p->where('contact', $contact));
    }

    public function test_no_contact_is_shown_when_the_organization_gave_none(): void
    {
        $this->competition(['organization_id' => $this->club->id, 'guest_token' => self::TOKEN], status: 'active');

        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p->where('competition.contact', null));
    }

    public function test_single_tenant_sites_never_name_the_organization(): void
    {
        config(['tenancy.multi' => false]);
        $race = $this->competition(['guest_token' => self::TOKEN], status: 'active');
        $user = User::factory()->create();

        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p->where('competition.organization', null));
        $this->actingAs($user)->get("/en/competitions/{$race->id}")->assertInertia(fn (Assert $p) => $p
            ->missing('competition.organization')
            ->where('contact', null));
        $this->actingAs($user)->get('/en/profile')->assertInertia(fn (Assert $p) => $p->where('organizations', null));
    }
}
