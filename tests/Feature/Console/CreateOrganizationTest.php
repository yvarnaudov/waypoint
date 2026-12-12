<?php

namespace Tests\Feature\Console;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_organization_administered_by_an_existing_account(): void
    {
        $admin = User::factory()->withoutOrganization()->create(['email' => 'coach@example.com']);

        $this->artisan('app:create-organization', ['name' => 'Sofia Runners', 'admin-email' => 'Coach@Example.com'])
            ->assertSuccessful();

        $organization = Organization::where('slug', 'sofia-runners')->sole();
        $this->assertSame('Sofia Runners', $organization->name);
        $this->assertSame(Role::Administrator, $admin->roleIn($organization));
    }

    public function test_it_refuses_an_unknown_account_or_a_name_already_taken(): void
    {
        User::factory()->create(['email' => 'coach@example.com']);
        Organization::factory()->create(['slug' => 'sofia-runners']);

        $this->artisan('app:create-organization', ['name' => 'Plovdiv', 'admin-email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('app:create-organization', ['name' => 'Sofia Runners', 'admin-email' => 'coach@example.com'])->assertFailed();

        $this->assertDatabaseMissing('organizations', ['name' => 'Plovdiv']);
        $this->assertSame(1, Organization::where('slug', 'sofia-runners')->count());
    }
}
