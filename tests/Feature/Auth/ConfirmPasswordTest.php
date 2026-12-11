<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfirmPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_confirmed(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/en/confirm-password', ['password' => 'password'])
            ->assertRedirect()
            ->assertSessionHas('auth.password_confirmed_at');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/en/confirm-password', ['password' => 'wrong'])
            ->assertSessionHasErrors('password');
    }

    public function test_password_is_required(): void
    {
        $this->actingAs(User::factory()->create())->post('/en/confirm-password', [])->assertSessionHasErrors('password');
    }

    public function test_guests_cannot_confirm(): void
    {
        $this->post('/en/confirm-password', ['password' => 'password'])->assertRedirect('/en/login');
    }
}
