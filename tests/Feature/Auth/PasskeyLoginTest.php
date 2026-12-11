<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\LaravelPasskeys\Models\Passkey;
use Tests\TestCase;

/**
 * The signature check itself belongs to the WebAuthn library and needs a real authenticator, so it is exercised in a
 * browser with a virtual one. These cover what this app adds around it.
 */
class PasskeyLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_options_ask_for_any_passkey_and_are_kept_for_the_check(): void
    {
        $this->getJson('/en/passkeys/options')
            ->assertOk()
            ->assertJsonStructure(['challenge', 'rpId'])
            ->assertJsonPath('allowCredentials', []);

        $this->assertNotNull(session('passkey-authentication-options'));
    }

    public function test_an_answer_without_options_signs_nobody_in(): void
    {
        $this->postJson('/en/passkeys/login', ['credential' => ['id' => 'x']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credential');

        $this->assertGuest();
    }

    public function test_a_forged_answer_signs_nobody_in(): void
    {
        $user = User::factory()->create();
        Passkey::factory()->create(['authenticatable_id' => $user->id]);

        $this->getJson('/en/passkeys/options');
        $this->postJson('/en/passkeys/login', ['credential' => ['id' => 'x', 'rawId' => 'x', 'type' => 'public-key', 'response' => []]])
            ->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_options_are_used_up_by_the_first_attempt(): void
    {
        $this->getJson('/en/passkeys/options');
        $this->postJson('/en/passkeys/login', ['credential' => ['id' => 'x']]);

        $this->assertNull(session('passkey-authentication-options'));
    }

    public function test_the_credential_is_required(): void
    {
        $this->postJson('/en/passkeys/login', [])->assertJsonValidationErrors('credential');
    }

    public function test_signed_in_users_do_not_use_the_passkey_login(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/en/passkeys/options')->assertRedirect('/en');
    }
}
