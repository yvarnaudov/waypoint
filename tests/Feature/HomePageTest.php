<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_home_without_a_user(): void
    {
        $this->get('/en')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')->where('auth.user', null));
    }

    public function test_shared_auth_props_expose_only_safe_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/en')->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'role' => 'competitor']));
    }
}
