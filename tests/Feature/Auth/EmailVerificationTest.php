<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verificationUrl(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'locale' => 'en',
            'id' => $user->id,
            'hash' => $hash ?? sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_unverified_user_sees_the_notice(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/en/verify-email')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('auth/VerifyEmail'));
    }

    public function test_verified_user_is_sent_home_from_the_notice(): void
    {
        $this->actingAs(User::factory()->create())->get('/en/verify-email')->assertRedirect('/en');
    }

    public function test_email_can_be_verified_with_a_signed_link(): void
    {
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user))->assertRedirect('/en');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Event::assertDispatched(Verified::class);
    }

    public function test_wrong_hash_or_unsigned_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user, 'bad-hash'))->assertForbidden();
        $this->actingAs($user)->get("/en/verify-email/{$user->id}/".sha1($user->email))->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_verification_email_can_be_resent_but_is_throttled(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        foreach (range(1, 6) as $_) {
            $this->actingAs($user)->post('/en/email/verification-notification')->assertRedirect();
        }
        $this->actingAs($user)->post('/en/email/verification-notification')->assertStatus(429);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_accounts_without_email_count_as_verified(): void
    {
        $this->assertTrue(User::factory()->qrOnly()->create()->hasVerifiedEmail());
    }
}
