<?php

namespace Tests\Feature\Auth;

use App\Models\LoginToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QrLoginTest extends TestCase
{
    use RefreshDatabase;

    private array $confirmed = ['auth.password_confirmed_at' => PHP_INT_MAX];

    private function issue(User $kid, bool $printed = false): string
    {
        [, $plain] = LoginToken::issue($kid, $printed);

        return $plain;
    }

    public function test_organizer_issues_a_token_and_receives_a_qr_code(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $response = $this->actingAs(User::factory()->organizer()->create())
            ->withSession($this->confirmed)
            ->postJson("/en/users/{$kid->id}/login-tokens")
            ->assertCreated()
            ->assertJsonPath('single_use', true)
            ->assertJsonStructure(['url', 'qr', 'single_use', 'expires_at']);

        $this->assertStringStartsWith('data:image/svg+xml', $response->json('qr'));
        $this->assertStringContainsString('/en/qr-login/', $response->json('url'));
        $this->assertSame(1, $kid->loginTokens()->count());
        // Only a hash is stored.
        $plain = basename($response->json('url'));
        $this->assertNotSame($plain, $kid->loginTokens()->first()->token_hash);
    }

    public function test_printed_cards_are_reusable_and_long_lived(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $this->actingAs(User::factory()->organizer()->create())
            ->withSession($this->confirmed)
            ->postJson("/en/users/{$kid->id}/login-tokens", ['printed' => true])
            ->assertCreated()
            ->assertJsonPath('single_use', false);

        $this->assertTrue($kid->loginTokens()->first()->expires_at->isAfter(now()->addDays(30)));
    }

    public function test_issue_validation(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $this->actingAs(User::factory()->organizer()->create())
            ->withSession($this->confirmed)
            ->postJson("/en/users/{$kid->id}/login-tokens", ['printed' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('printed');
    }

    public function test_competitors_cannot_issue_tokens(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $this->actingAs(User::factory()->create())->withSession($this->confirmed)
            ->postJson("/en/users/{$kid->id}/login-tokens")->assertForbidden();
        $this->assertSame(0, $kid->loginTokens()->count());
    }

    public function test_guests_cannot_issue_tokens(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $this->postJson("/en/users/{$kid->id}/login-tokens")->assertUnauthorized();
    }

    public function test_organizer_must_confirm_their_password_first(): void
    {
        $kid = User::factory()->qrOnly()->create();

        $this->actingAs(User::factory()->organizer()->create())
            ->postJson("/en/users/{$kid->id}/login-tokens")
            ->assertStatus(423);
    }

    public function test_organizer_cannot_issue_tokens_for_staff_accounts(): void
    {
        $admin = User::factory()->administrator()->create();
        $organizer = User::factory()->organizer()->create();

        $this->actingAs(User::factory()->organizer()->create())->withSession($this->confirmed)
            ->postJson("/en/users/{$admin->id}/login-tokens")->assertForbidden();
        $this->actingAs(User::factory()->organizer()->create())->withSession($this->confirmed)
            ->postJson("/en/users/{$organizer->id}/login-tokens")->assertForbidden();

        $this->actingAs(User::factory()->administrator()->create())->withSession($this->confirmed)
            ->postJson("/en/users/{$organizer->id}/login-tokens")->assertCreated();
    }

    public function test_confirm_page_shows_only_the_name_and_does_not_log_in(): void
    {
        $kid = User::factory()->qrOnly()->create(['name' => 'Maria']);
        $token = $this->issue($kid);

        $this->get("/en/qr-login/{$token}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('auth/QrLogin')
            ->where('name', 'Maria')
            ->missing('user'));

        $this->assertGuest();
    }

    public function test_kid_can_log_in_by_qr_and_the_account_passes_verified_middleware(): void
    {
        $kid = User::factory()->qrOnly()->create();
        $token = $this->issue($kid);

        $this->post("/en/qr-login/{$token}")->assertRedirect('/en');

        $this->assertAuthenticatedAs($kid);
        $this->assertTrue($kid->hasVerifiedEmail());
    }

    public function test_on_screen_codes_are_single_use(): void
    {
        $token = $this->issue(User::factory()->qrOnly()->create());

        $this->post("/en/qr-login/{$token}")->assertRedirect('/en');
        $this->post('/en/logout');

        $this->post("/en/qr-login/{$token}")->assertSessionHasErrors('token');
        $this->assertGuest();
    }

    public function test_printed_cards_work_repeatedly_until_revoked(): void
    {
        $kid = User::factory()->qrOnly()->create();
        $token = $this->issue($kid, printed: true);

        $this->post("/en/qr-login/{$token}")->assertRedirect('/en');
        $this->post('/en/logout');
        $this->post("/en/qr-login/{$token}")->assertRedirect('/en');
        $this->post('/en/logout');

        $this->actingAs(User::factory()->organizer()->create())->withSession($this->confirmed)
            ->deleteJson("/en/users/{$kid->id}/login-tokens")->assertNoContent();
        $this->post('/en/logout');

        $this->post("/en/qr-login/{$token}")->assertSessionHasErrors('token');
        $this->assertGuest();
    }

    public function test_expired_tokens_are_rejected(): void
    {
        $kid = User::factory()->qrOnly()->create();
        $token = $this->issue($kid);

        $this->travel(LoginToken::SCREEN_TTL_MINUTES + 1)->minutes();

        $this->post("/en/qr-login/{$token}")->assertSessionHasErrors('token');
        $this->get("/en/qr-login/{$token}")->assertInertia(fn (Assert $p) => $p->where('name', null));
        $this->assertGuest();
    }

    public function test_unknown_malformed_and_deleted_user_tokens_are_rejected(): void
    {
        $this->post('/en/qr-login/'.str_repeat('a', 48))->assertSessionHasErrors('token');
        $this->post('/en/qr-login/too-short')->assertNotFound();
        $this->get('/en/qr-login/'.str_repeat('!', 48))->assertNotFound();

        $kid = User::factory()->qrOnly()->create();
        $token = $this->issue($kid);
        $kid->delete();
        $this->post("/en/qr-login/{$token}")->assertSessionHasErrors('token');
        $this->assertGuest();
    }

    public function test_qr_login_is_rate_limited_per_ip(): void
    {
        foreach (range(1, 10) as $_) {
            $this->post('/en/qr-login/'.str_repeat('a', 48));
        }

        $this->post('/en/qr-login/'.str_repeat('a', 48))->assertStatus(429);
    }

    public function test_a_room_of_kids_signing_in_from_one_ip_is_not_throttled(): void
    {
        // Far more than the old 10-requests-a-minute cap: every kid at an event shares the venue Wi-Fi.
        foreach (range(1, 25) as $i) {
            $token = $this->issue(User::factory()->qrOnly()->create());

            $this->get("/en/qr-login/{$token}")->assertOk();
            $this->post("/en/qr-login/{$token}")->assertRedirect('/en');
            $this->post('/en/logout');
        }
    }

    public function test_guessing_tokens_is_throttled_by_failed_attempts(): void
    {
        $guess = fn () => '/en/qr-login/'.str_repeat('a', 48);

        foreach (range(1, 10) as $i) {
            $this->post($guess())->assertSessionHasErrors('token');
        }

        $this->post($guess())->assertTooManyRequests();
        $this->get($guess())->assertTooManyRequests();

        // The throttle also stops a valid token from being tried once guessing has been detected.
        $valid = $this->issue(User::factory()->qrOnly()->create());
        $this->post("/en/qr-login/{$valid}")->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_failures_are_counted_per_ip(): void
    {
        foreach (range(1, 10) as $i) {
            $this->post('/en/qr-login/'.str_repeat('a', 48))->assertSessionHasErrors('token');
        }

        $valid = $this->issue(User::factory()->qrOnly()->create());

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post("/en/qr-login/{$valid}")->assertRedirect('/en');
    }
}
