<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ivan Petrov',
            'email' => 'Ivan@Example.com',
            'phone' => '0888123456',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ], $overrides);
    }

    public function test_on_a_multi_tenant_site_a_new_account_belongs_to_no_organization_yet(): void
    {
        config(['tenancy.multi' => true]);

        $this->post('/en/register', $this->payload())->assertRedirect('/en');

        $this->assertTrue(User::firstWhere('email', 'ivan@example.com')->organizations->isEmpty());
    }

    public function test_on_a_multi_tenant_site_naming_an_organization_creates_it_with_the_founder_as_administrator(): void
    {
        config(['tenancy.multi' => true]);

        $this->get('/en/register')->assertInertia(fn (Assert $p) => $p->where('canCreateOrganization', true));
        $this->post('/en/register', $this->payload(['organization_name' => '  Спортен   клуб ']))->assertRedirect('/en');

        $organization = Organization::where('name', 'Спортен клуб')->sole();
        $this->assertSame('sporten-klub', $organization->slug);
        $this->assertSame(Role::Administrator, User::firstWhere('email', 'ivan@example.com')->roleIn($organization));
    }

    public function test_two_organizations_may_share_a_name_but_never_a_slug(): void
    {
        config(['tenancy.multi' => true]);

        $this->post('/en/register', $this->payload(['organization_name' => 'Runners']));
        $this->post('/en/logout');
        $this->post('/en/register', $this->payload(['email' => 'maria@example.com', 'organization_name' => 'Runners']));

        $slugs = Organization::where('name', 'Runners')->pluck('slug');
        $this->assertCount(2, $slugs);
        $this->assertCount(2, $slugs->unique());
    }

    public function test_single_tenant_sites_refuse_to_create_an_organization_at_sign_up(): void
    {
        $this->post('/en/register', $this->payload(['organization_name' => 'Runners']))
            ->assertSessionHasErrors('organization_name');

        $this->get('/en/register')->assertInertia(fn (Assert $p) => $p->where('canCreateOrganization', false));
        $this->assertDatabaseMissing('organizations', ['name' => 'Runners']);
        $this->assertDatabaseMissing('users', ['email' => 'ivan@example.com']);
    }

    public function test_registration_page_renders(): void
    {
        $this->get('/en/register')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/Register'));
    }

    public function test_user_can_register_as_competitor_and_gets_verification_email(): void
    {
        Notification::fake();

        $this->post('/en/register', $this->payload())->assertRedirect('/en');

        $user = User::firstWhere('email', 'ivan@example.com');
        $this->assertNotNull($user);
        $this->assertSame(Role::Competitor, $user->role);
        $this->assertNotNull($user->password_set_at);
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_role_cannot_be_chosen_by_the_registrant(): void
    {
        $this->post('/en/register', $this->payload(['role' => 'administrator']))->assertRedirect();

        $this->assertSame(Role::Competitor, User::firstWhere('email', 'ivan@example.com')->role);
    }

    public function test_validation_rules(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/en/register', [])->assertSessionHasErrors(['name', 'email', 'password']);
        $this->post('/en/register', $this->payload(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/en/register', $this->payload(['email' => 'taken@example.com']))->assertSessionHasErrors('email');
        $this->post('/en/register', $this->payload(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post('/en/register', $this->payload(['password_confirmation' => 'different']))->assertSessionHasErrors('password');
        $this->post('/en/register', $this->payload(['name' => str_repeat('a', 256)]))->assertSessionHasErrors('name');

        $this->assertGuest();
    }

    public function test_authenticated_users_cannot_open_registration(): void
    {
        $this->actingAs(User::factory()->create())->get('/en/register')->assertRedirect('/en');
    }
}
