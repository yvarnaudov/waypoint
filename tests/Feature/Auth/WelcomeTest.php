<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    private function createdByOrganizer(): User
    {
        return User::factory()->unverified()->create(['password_set_at' => null]);
    }

    private function link(User $user): string
    {
        return URL::temporarySignedRoute('welcome', now()->addDay(), ['locale' => 'en', 'user' => $user->id]);
    }

    public function test_welcome_notification_carries_a_24h_signed_link(): void
    {
        Notification::fake();
        $user = $this->createdByOrganizer();

        $user->sendWelcomeNotification();

        Notification::assertSentTo($user, WelcomeNotification::class, function ($n) use ($user) {
            $mail = $n->toMail($user);

            return str_contains($mail->actionUrl, '/welcome/'.$user->id) && str_contains($mail->actionUrl, 'signature=');
        });
    }

    public function test_user_sets_a_password_through_the_link_and_is_logged_in_and_verified(): void
    {
        $user = $this->createdByOrganizer();
        $link = $this->link($user);

        $this->get($link)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('auth/Welcome')
            ->where('name', $user->name)
            ->where('submitUrl', $link));

        $this->post($link, ['password' => 'my-new-pass', 'password_confirmation' => 'my-new-pass'])->assertRedirect('/en');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('my-new-pass', $user->fresh()->password));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_cannot_be_reused_after_the_password_is_set(): void
    {
        $user = $this->createdByOrganizer();
        $link = $this->link($user);
        $this->post($link, ['password' => 'my-new-pass', 'password_confirmation' => 'my-new-pass']);
        $this->post('/en/logout');

        $this->get($link)->assertForbidden();
        $this->post($link, ['password' => 'attacker-pass', 'password_confirmation' => 'attacker-pass'])->assertForbidden();
        $this->assertTrue(Hash::check('my-new-pass', $user->fresh()->password));
    }

    public function test_unsigned_tampered_and_expired_links_are_rejected(): void
    {
        $user = $this->createdByOrganizer();

        $this->get("/en/welcome/{$user->id}")->assertForbidden();
        $this->get($this->link($user).'x')->assertForbidden();

        $link = $this->link($user);
        $this->travel(25)->hours();
        $this->get($link)->assertForbidden();
    }

    public function test_password_validation(): void
    {
        $link = $this->link($this->createdByOrganizer());

        $this->post($link, [])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($link, ['password' => 'long-enough-pass', 'password_confirmation' => 'nope'])->assertSessionHasErrors('password');
    }
}
