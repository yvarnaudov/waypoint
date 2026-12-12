<?php

namespace Tests\Feature\Profile;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganizationSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $club;

    private Organization $school;

    /** Organizer at the club, only a runner at the school. */
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.multi' => true]);
        $this->club = Organization::factory()->create(['name' => 'Club']);
        $this->school = Organization::factory()->create(['name' => 'School']);
        $this->user = User::factory()->organizer($this->club)->create();
        $this->user->organizations()->attach($this->school, ['role' => Role::Competitor]);
    }

    public function test_the_role_is_the_one_in_the_organization_being_worked_in(): void
    {
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);

        $this->get('/en/administration/competitions')->assertOk();
        $this->get('/en')->assertInertia(fn (Assert $p) => $p
            ->where('auth.user.role', 'organizer')
            ->where('tenancy.current.name', 'Club')
            ->has('tenancy.organizations', 2));

        $this->post("/en/organizations/{$this->school->id}/switch")->assertRedirect('/en');

        $this->get('/en/administration/competitions')->assertForbidden();
        $this->get('/en')->assertInertia(fn (Assert $p) => $p
            ->where('auth.user.role', 'competitor')
            ->where('tenancy.current.name', 'School'));
    }

    public function test_nobody_can_switch_to_an_organization_they_do_not_belong_to(): void
    {
        $other = Organization::factory()->create();

        $this->actingAs($this->user)->post("/en/organizations/{$other->id}/switch")->assertForbidden();

        $this->assertNull(session('organization_id'));
    }

    public function test_single_tenant_sites_have_nothing_to_switch_and_never_mention_organizations(): void
    {
        config(['tenancy.multi' => false]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/en/organizations/'.Organization::default()->id.'/switch')->assertForbidden();
        $this->actingAs($user)->get('/en')->assertInertia(fn (Assert $p) => $p->where('tenancy', null));
    }
}
