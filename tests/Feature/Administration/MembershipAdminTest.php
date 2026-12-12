<?php

namespace Tests\Feature\Administration;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Someone who also belongs to other organizations: here an organization changes only their place in it (role,
 * membership), never the account they share with the others.
 */
class MembershipAdminTest extends TestCase
{
    use RefreshDatabase;

    private Organization $club;

    private Organization $school;

    /** A runner of both the club and the school. */
    private User $shared;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tenancy.multi' => true]);
        $this->club = Organization::factory()->create(['name' => 'Club']);
        $this->school = Organization::factory()->create(['name' => 'School']);
        $this->shared = User::factory()->inOrganization($this->club)->create(['name' => 'Ivan']);
        $this->shared->organizations()->attach($this->school, ['role' => Role::Competitor]);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    public function test_the_list_offers_role_and_removal_but_not_the_account(): void
    {
        $this->as(User::factory()->administrator($this->club)->create())
            ->get('/en/administration/users?search=ivan')
            ->assertInertia(fn (Assert $p) => $p
                ->where('users.data.0.can_manage', false)
                ->where('users.data.0.can_manage_membership', true)
                ->where('users.data.0.in_other_organizations', true));
    }

    public function test_administrators_change_the_role_here_without_touching_the_other_organization(): void
    {
        $admin = User::factory()->administrator($this->club)->create();

        $this->as($admin)->get("/en/administration/users/{$this->shared->id}/edit")
            ->assertInertia(fn (Assert $p) => $p->where('user.account_editable', false));

        $this->as($admin)->put("/en/administration/users/{$this->shared->id}", ['role' => 'organizer'])->assertRedirect();

        $this->assertSame(Role::Organizer, $this->shared->fresh()->roleIn($this->club));
        $this->assertSame(Role::Competitor, $this->shared->fresh()->roleIn($this->school));
    }

    public function test_the_shared_account_details_cannot_be_changed_from_one_organization(): void
    {
        $this->as(User::factory()->administrator($this->club)->create())
            ->putJson("/en/administration/users/{$this->shared->id}", ['name' => 'Hacked', 'email' => 'mine@example.com', 'role' => 'competitor'])
            ->assertJsonValidationErrors(['name', 'email']);

        $this->assertSame('Ivan', $this->shared->fresh()->name);
    }

    public function test_removing_someone_takes_them_out_of_this_organization_only(): void
    {
        $this->as(User::factory()->organizer($this->club)->create())
            ->delete("/en/administration/users/{$this->shared->id}/membership")
            ->assertRedirect()
            ->assertSessionHas('message', 'Ivan was removed from the organization.');

        $this->assertFalse($this->shared->fresh()->belongsToOrganization($this->club));
        $this->assertTrue($this->shared->fresh()->belongsToOrganization($this->school));
        $this->assertNotSoftDeleted($this->shared);
    }

    public function test_organizers_cannot_remove_staff_and_nobody_removes_a_stranger(): void
    {
        $organizer = User::factory()->organizer($this->club)->create();
        $staff = User::factory()->organizer($this->club)->create();
        $stranger = User::factory()->inOrganization($this->school)->create();

        $this->as($organizer)->deleteJson("/en/administration/users/{$staff->id}/membership")->assertForbidden();
        $this->as($organizer)->deleteJson("/en/administration/users/{$stranger->id}/membership")->assertForbidden();

        $this->assertTrue($staff->fresh()->belongsToOrganization($this->club));
        $this->assertTrue($stranger->fresh()->belongsToOrganization($this->school));
    }

    public function test_nobody_removes_themselves(): void
    {
        $admin = User::factory()->administrator($this->club)->create();
        User::factory()->administrator($this->club)->create();

        $this->as($admin)->deleteJson("/en/administration/users/{$admin->id}/membership")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'cannot_remove_self');
    }

    public function test_the_last_administrator_cannot_step_down(): void
    {
        $last = User::factory()->administrator($this->club)->create();

        $this->as($last)->putJson("/en/administration/users/{$last->id}", ['name' => $last->name, 'role' => 'organizer'])
            ->assertJsonValidationErrors(['role' => 'The organization needs at least one administrator. Make someone else an administrator first.']);

        $this->assertSame(Role::Administrator, $last->fresh()->roleIn($this->club));
    }

    public function test_an_administrator_steps_down_once_there_is_another(): void
    {
        $admin = User::factory()->administrator($this->club)->create();
        User::factory()->administrator($this->club)->create();

        $this->as($admin)->put("/en/administration/users/{$admin->id}", ['name' => $admin->name, 'role' => 'organizer'])->assertRedirect();

        $this->assertSame(Role::Organizer, $admin->fresh()->roleIn($this->club));
    }
}
