<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $this->get('/bg/login')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('auth/Login')
            ->where('locale', 'bg')
            ->has('translations'));
    }

    public function test_user_can_log_in_and_password_is_marked_confirmed(): void
    {
        $user = User::factory()->create();

        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/en')
            ->assertSessionHas('auth.password_confirmed_at');

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_is_case_insensitive(): void
    {
        $user = User::factory()->create(['email' => 'kid@example.com']);

        $this->post('/en/login', ['email' => ' KID@example.com ', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/en/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_validation_rules(): void
    {
        $this->post('/en/login', [])->assertSessionHasErrors(['email', 'password']);
        $this->post('/en/login', ['email' => 'nope', 'password' => 'x'])->assertSessionHasErrors('email');
        $this->post('/en/login', ['email' => 'a@b.co', 'password' => ['array']])->assertSessionHasErrors('password');
        $this->post('/en/login', ['email' => 'a@b.co', 'password' => 'x', 'remember' => 'maybe'])->assertSessionHasErrors('remember');
    }

    public function test_deleted_users_cannot_log_in(): void
    {
        $user = User::factory()->create();
        $user->delete();

        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $_) {
            $this->post('/en/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        // Even the right password is refused while locked out.
        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/en/logout')->assertRedirect('/en');

        $this->assertGuest();
    }

    public function test_guests_are_sent_to_the_localized_login_page(): void
    {
        $this->post('/bg/logout')->assertRedirect('/bg/login');
    }

    public function test_guest_redirect_keeps_the_requested_locale(): void
    {
        $this->post('/en/logout')->assertRedirect('/en/login');
        $this->post('/bg/logout')->assertRedirect('/bg/login');
    }
}
