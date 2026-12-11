<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_is_sent_and_response_does_not_leak_account_existence(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post('/en/forgot-password', ['email' => $user->email]);
        $unknown = $this->post('/en/forgot-password', ['email' => 'nobody@example.com']);

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
        $this->assertSame(session('status'), $known->getSession()->get('status'));
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
    }

    public function test_forgot_password_validation(): void
    {
        $this->post('/en/forgot-password', [])->assertSessionHasErrors('email');
        $this->post('/en/forgot-password', ['email' => 'bad'])->assertSessionHasErrors('email');
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->get("/en/reset-password/{$token}?email={$user->email}")->assertOk();

        $this->post('/en/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('/en/login');

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/en/reset-password', [
            'token' => 'wrong',
            'email' => $user->email,
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_reset_validation(): void
    {
        $this->post('/en/reset-password', [])->assertSessionHasErrors(['token', 'email', 'password']);
        $this->post('/en/reset-password', ['token' => 't', 'email' => 'a@b.co', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
    }
}
