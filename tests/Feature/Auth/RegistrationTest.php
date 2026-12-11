<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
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
