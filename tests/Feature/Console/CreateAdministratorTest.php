<?php

namespace Tests\Feature\Console;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateAdministratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_administrator_who_can_sign_in(): void
    {
        $this->artisan('app:create-admin', ['email' => 'Boss@Example.com', 'name' => 'Boss', '--password' => 'long-enough-1'])
            ->assertSuccessful();

        $user = User::where('email', 'boss@example.com')->firstOrFail();
        $this->assertSame(Role::Administrator, $user->role);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(auth()->validate(['email' => 'boss@example.com', 'password' => 'long-enough-1']));
    }

    public function test_it_promotes_an_existing_user_without_touching_their_password(): void
    {
        $user = User::factory()->create(['email' => 'kid@example.com']);
        $hash = $user->password;

        $this->artisan('app:create-admin', ['email' => 'kid@example.com'])->assertSuccessful();

        $this->assertSame(Role::Administrator, $user->fresh()->role);
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_it_rejects_a_short_password(): void
    {
        $this->artisan('app:create-admin', ['email' => 'a@example.com', '--password' => 'short'])->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'a@example.com']);
    }
}
