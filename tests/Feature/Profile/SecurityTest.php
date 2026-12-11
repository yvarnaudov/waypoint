<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\LaravelPasskeys\Models\Passkey;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private array $confirmed = ['auth.password_confirmed_at' => PHP_INT_MAX];

    private function signedIn(?User $user = null): static
    {
        return $this->actingAs($user ?? User::factory()->create())->withSession($this->confirmed);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/en/profile/security')->assertRedirect('/en/login');
        $this->postJson('/en/profile/security/passkeys/options')->assertUnauthorized();
    }

    public function test_a_stale_password_confirmation_asks_for_the_password_again(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession(['auth.password_confirmed_at' => time() - 86400])
            ->get('/en/profile/security')
            ->assertRedirect('/en/confirm-password');
    }

    public function test_the_page_shows_the_current_state(): void
    {
        $user = User::factory()->create();
        Passkey::factory()->create(['authenticatable_id' => $user->id, 'name' => 'Laptop']);
        Passkey::factory()->create(['name' => 'Someone else']);

        $this->signedIn($user)->get('/en/profile/security')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('profile/Security')
            ->where('two_factor.enabled', false)
            ->where('two_factor.enrolling', false)
            ->where('two_factor.qr', null)
            ->has('passkeys', 1)
            ->where('passkeys.0.name', 'Laptop'));
    }

    public function test_enrolling_shows_a_qr_code_and_secret_but_changes_nothing_until_confirmed(): void
    {
        $user = User::factory()->create();

        $this->signedIn($user)->post('/en/profile/security/two-factor')->assertRedirect('/en/profile/security');

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertFalse($user->hasTwoFactorEnabled());

        $this->signedIn($user)->get('/en/profile/security')->assertInertia(fn (Assert $p) => $p
            ->where('two_factor.enrolling', true)
            ->where('two_factor.secret', $user->two_factor_secret)
            ->where('two_factor.qr', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml')));
    }

    public function test_a_right_code_turns_it_on_and_shows_recovery_codes_once(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->post('/en/profile/security/two-factor');
        $secret = $user->refresh()->two_factor_secret;

        $this->signedIn($user)
            ->post('/en/profile/security/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertRedirect('/en/profile/security');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertCount(8, $user->two_factor_recovery_codes);

        $this->signedIn($user)->get('/en/profile/security')->assertInertia(fn (Assert $p) => $p
            ->where('recovery_codes', $user->two_factor_recovery_codes)
            ->where('two_factor.secret', null)
            ->where('two_factor.recovery_codes_left', 8));

        $this->signedIn($user)->get('/en/profile/security')->assertInertia(fn (Assert $p) => $p->where('recovery_codes', null));
    }

    public function test_a_wrong_code_leaves_it_off(): void
    {
        $user = User::factory()->create();
        $this->signedIn($user)->post('/en/profile/security/two-factor');

        $this->signedIn($user)->post('/en/profile/security/two-factor/confirm', ['code' => '123456'])->assertSessionHasErrors('code');

        $this->assertFalse($user->refresh()->hasTwoFactorEnabled());
    }

    public function test_enrolling_again_does_not_replace_the_secret_of_an_active_account(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => []]);

        $this->signedIn($user)->post('/en/profile/security/two-factor');

        $this->assertSame('JBSWY3DPEHPK3PXP', $user->refresh()->two_factor_secret);
    }

    public function test_recovery_codes_can_be_replaced(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['old-codes']]);

        $this->signedIn($user)->post('/en/profile/security/two-factor/recovery-codes')->assertRedirect();

        $this->assertCount(8, $user->refresh()->two_factor_recovery_codes);
        $this->assertNotContains('old-codes', $user->two_factor_recovery_codes);
    }

    public function test_recovery_codes_need_two_factor_to_be_on(): void
    {
        $this->signedIn()->post('/en/profile/security/two-factor/recovery-codes')->assertNotFound();
    }

    public function test_it_can_be_turned_off(): void
    {
        $user = User::factory()->create(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['a']]);

        $this->signedIn($user)->delete('/en/profile/security/two-factor')->assertRedirect('/en/profile/security');

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
    }

    public function test_passkey_options_are_issued_and_remembered_for_the_check(): void
    {
        $user = User::factory()->create();

        $this->signedIn($user)->postJson('/en/profile/security/passkeys/options')
            ->assertOk()
            ->assertJsonStructure(['challenge', 'rp' => ['id', 'name'], 'user' => ['id', 'name', 'displayName']])
            ->assertJsonPath('user.name', $user->email);

        $this->assertNotNull(session('passkey-registration-options'));
    }

    public function test_a_passkey_without_options_or_with_a_bad_answer_is_refused(): void
    {
        $user = User::factory()->create();

        $this->signedIn($user)->postJson('/en/profile/security/passkeys', ['credential' => ['id' => 'x']])->assertUnprocessable();

        $this->signedIn($user)->postJson('/en/profile/security/passkeys/options');
        $this->postJson('/en/profile/security/passkeys', ['credential' => ['id' => 'x', 'type' => 'public-key']])->assertUnprocessable()->assertJsonValidationErrors('credential');

        $this->assertSame(0, $user->passkeys()->count());
    }

    public function test_passkeys_are_capped(): void
    {
        $user = User::factory()->create();
        Passkey::factory()->count(10)->create(['authenticatable_id' => $user->id]);

        $this->signedIn($user)->postJson('/en/profile/security/passkeys/options')->assertUnprocessable();
    }

    public function test_a_passkey_can_be_renamed_and_removed_by_its_owner_only(): void
    {
        $owner = User::factory()->create();
        $passkey = Passkey::factory()->create(['authenticatable_id' => $owner->id, 'name' => 'Old']);

        $this->signedIn()->put("/en/profile/security/passkeys/{$passkey->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->signedIn()->delete("/en/profile/security/passkeys/{$passkey->id}")->assertNotFound();
        $this->assertSame('Old', $passkey->refresh()->name);

        $this->signedIn($owner)->put("/en/profile/security/passkeys/{$passkey->id}", ['name' => 'Phone'])->assertRedirect();
        $this->assertSame('Phone', $passkey->refresh()->name);

        $this->signedIn($owner)->put("/en/profile/security/passkeys/{$passkey->id}", ['name' => ''])->assertSessionHasErrors('name');

        $this->signedIn($owner)->delete("/en/profile/security/passkeys/{$passkey->id}")->assertRedirect();
        $this->assertModelMissing($passkey);
    }
}
