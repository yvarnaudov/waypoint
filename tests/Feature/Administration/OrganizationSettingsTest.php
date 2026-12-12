<?php

namespace Tests\Feature\Administration;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class OrganizationSettingsTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private Organization $club;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.multi' => true]);
        $this->club = Organization::factory()->create(['name' => 'Club', 'slug' => 'club']);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    public function test_administrators_rename_their_organization_and_its_slug_stays(): void
    {
        $admin = User::factory()->administrator($this->club)->create();
        $this->competition(['organization_id' => $this->club->id]);

        $this->as($admin)->get('/en/administration/organization')->assertInertia(fn (Assert $p) => $p
            ->component('administration/organization/Edit')
            ->where('organization', ['name' => 'Club', 'contact_email' => null, 'contact_phone' => null, 'members_count' => 1, 'competitions_count' => 1]));

        $this->as($admin)->put('/en/administration/organization', ['name' => '  Sofia   Runners '])
            ->assertRedirect()
            ->assertSessionHas('message', 'Organization saved.');

        $this->assertSame('Sofia Runners', $this->club->fresh()->name);
        $this->assertSame('club', $this->club->fresh()->slug);
    }

    public function test_administrators_set_and_clear_the_public_contact(): void
    {
        $admin = User::factory()->administrator($this->club)->create();

        $this->as($admin)->put('/en/administration/organization', ['name' => 'Club', 'contact_email' => ' Info@Club.BG ', 'contact_phone' => ' 0888 123 456 '])
            ->assertRedirect();
        $this->assertSame(['email' => 'info@club.bg', 'phone' => '0888 123 456'], $this->club->fresh()->contact());

        $this->as($admin)->put('/en/administration/organization', ['name' => 'Club', 'contact_email' => '', 'contact_phone' => ''])
            ->assertRedirect();
        $this->assertNull($this->club->fresh()->contact());
    }

    #[TestWith([Role::Organizer])]
    #[TestWith([Role::Competitor])]
    public function test_only_administrators_may_change_the_organization(Role $role): void
    {
        $member = User::factory()->inOrganization($this->club, $role)->create();

        $this->as($member)->get('/en/administration/organization')->assertForbidden();
        $this->as($member)->put('/en/administration/organization', ['name' => 'Taken over'])->assertForbidden();

        $this->assertSame('Club', $this->club->fresh()->name);
    }

    public function test_an_administrator_elsewhere_cannot_change_the_organization_being_worked_in(): void
    {
        $user = User::factory()->administrator($this->club)->create();
        $school = Organization::factory()->create(['name' => 'School']);
        $user->organizations()->attach($school, ['role' => Role::Competitor]);

        $this->as($user)->post("/en/organizations/{$school->id}/switch");
        $this->put('/en/administration/organization', ['name' => 'Taken over'])->assertForbidden();

        $this->assertSame('School', $school->fresh()->name);
    }

    public function test_the_name_is_required_and_kept_reasonable(): void
    {
        $admin = User::factory()->administrator($this->club)->create();
        $put = fn (array $data) => $this->as($admin)->putJson('/en/administration/organization', $data);

        $put([])->assertJsonValidationErrors('name');
        $put(['name' => ' x '])->assertJsonValidationErrors('name');
        $put(['name' => str_repeat('a', 101)])->assertJsonValidationErrors('name');
        $put(['name' => 'Club', 'contact_email' => 'not-an-email'])->assertJsonValidationErrors('contact_email');
        $put(['name' => 'Club', 'contact_phone' => str_repeat('1', 51)])->assertJsonValidationErrors('contact_phone');
        $this->assertSame('Club', $this->club->fresh()->name);
    }

    public function test_single_tenant_sites_have_no_organization_settings(): void
    {
        config(['tenancy.multi' => false]);

        $this->as(User::factory()->administrator()->create())->get('/en/administration/organization')->assertForbidden();
    }
}
