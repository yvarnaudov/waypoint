<?php

namespace Tests\Feature\Auth;

use App\Models\LoginToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorLoginTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private function withTwoFactor(array $attributes = []): User
    {
        return User::factory()->create([
            'two_factor_secret' => self::SECRET,
            'two_factor_recovery_codes' => ['aaaaa-bbbbb', 'ccccc-ddddd'],
            'two_factor_confirmed_at' => now(),
            ...$attributes,
        ]);
    }

    private function validCode(): string
    {
        return (new Google2FA)->getCurrentOtp(self::SECRET);
    }

    private function passPassword(User $user): void
    {
        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/en/two-factor-challenge');
    }

    public function test_a_correct_password_alone_does_not_sign_in_an_account_with_two_factor(): void
    {
        $user = $this->withTwoFactor();

        $this->passPassword($user);

        $this->assertGuest();
    }

    public function test_an_unconfirmed_enrollment_does_not_ask_for_a_code(): void
    {
        $user = $this->withTwoFactor(['two_factor_confirmed_at' => null]);

        $this->post('/en/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/en');

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_challenge_page_needs_a_password_step_first(): void
    {
        $this->get('/en/two-factor-challenge')->assertRedirect('/en/login');
    }

    public function test_the_challenge_page_renders_after_the_password_step(): void
    {
        $this->passPassword($this->withTwoFactor());

        $this->get('/en/two-factor-challenge')->assertOk()->assertInertia(fn (Assert $p) => $p->component('auth/TwoFactorChallenge'));
    }

    public function test_a_valid_code_signs_in_and_counts_as_password_confirmation(): void
    {
        $user = $this->withTwoFactor();
        $this->passPassword($user);

        $this->post('/en/two-factor-challenge', ['code' => $this->validCode()])
            ->assertRedirect('/en')
            ->assertSessionHas('auth.password_confirmed_at');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_with_spaces_is_accepted(): void
    {
        $user = $this->withTwoFactor();
        $this->passPassword($user);
        $code = $this->validCode();

        $this->post('/en/two-factor-challenge', ['code' => substr($code, 0, 3).' '.substr($code, 3)]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        $this->passPassword($this->withTwoFactor());

        $this->post('/en/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_code_can_only_be_used_once(): void
    {
        $user = $this->withTwoFactor();
        $code = $this->validCode();

        $this->passPassword($user);
        $this->post('/en/two-factor-challenge', ['code' => $code]);
        $this->assertAuthenticatedAs($user);

        $this->post('/en/logout');
        $this->passPassword($user);
        $this->post('/en/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once_and_is_then_used_up(): void
    {
        $user = $this->withTwoFactor();
        $this->passPassword($user);

        $this->post('/en/two-factor-challenge', ['recovery_code' => 'AAAAA-BBBBB'])->assertRedirect('/en');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['ccccc-ddddd'], $user->fresh()->two_factor_recovery_codes);

        $this->post('/en/logout');
        $this->passPassword($user);
        $this->post('/en/two-factor-challenge', ['recovery_code' => 'aaaaa-bbbbb'])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_guessing_codes_is_cut_off_even_when_the_right_one_follows(): void
    {
        $user = $this->withTwoFactor();
        $this->passPassword($user);

        foreach (range(1, 5) as $attempt) {
            $this->post('/en/two-factor-challenge', ['code' => '00000'.$attempt])->assertSessionHasErrors('code');
        }

        $this->post('/en/two-factor-challenge', ['code' => $this->validCode()])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_the_waiting_login_expires(): void
    {
        $user = $this->withTwoFactor();
        $this->passPassword($user);

        $this->travel(11)->minutes();

        $this->post('/en/two-factor-challenge', ['code' => $this->validCode()])->assertRedirect('/en/login');

        $this->assertGuest();
    }

    public function test_remember_me_survives_the_challenge(): void
    {
        $user = $this->withTwoFactor();
        $this->post('/en/login', ['email' => $user->email, 'password' => 'password', 'remember' => true]);

        $response = $this->post('/en/two-factor-challenge', ['code' => $this->validCode()]);

        $response->assertCookie(\Auth::guard('web')->getRecallerName());
    }

    public function test_a_qr_card_does_not_skip_the_authenticator_code(): void
    {
        $user = $this->withTwoFactor();
        [, $plain] = LoginToken::issue($user, false);

        $this->post("/en/qr-login/{$plain}")->assertRedirect('/en/two-factor-challenge');

        $this->assertGuest();

        $this->post('/en/two-factor-challenge', ['code' => $this->validCode()]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_secret_is_encrypted_at_rest_and_never_serialized(): void
    {
        $user = $this->withTwoFactor();

        $this->assertNotSame(self::SECRET, \DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->toArray());
    }
}
