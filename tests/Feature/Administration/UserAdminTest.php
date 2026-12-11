<?php

namespace Tests\Feature\Administration;

use App\Enums\Role;
use App\Models\LoginToken;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserAdminTest extends TestCase
{
    use RefreshDatabase;

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    public function test_creating_a_user_with_an_email_sends_a_welcome_link_and_a_random_password(): void
    {
        Notification::fake();

        $this->as(User::factory()->organizer()->create())
            ->post('/en/administration/users', ['name' => 'Maria', 'email' => ' Maria@Example.com ', 'phone' => '0888'])
            ->assertRedirect('/en/administration/users');

        $user = User::firstWhere('email', 'maria@example.com');
        $this->assertSame(Role::Competitor, $user->role);
        $this->assertNull($user->password_set_at);
        Notification::assertSentTo($user, WelcomeNotification::class);
    }

    public function test_creating_a_user_without_an_email_makes_a_qr_only_account(): void
    {
        Notification::fake();

        $this->as(User::factory()->organizer()->create())
            ->post('/en/administration/users', ['name' => 'Little Ivan', 'email' => ''])->assertRedirect();

        $kid = User::firstWhere('name', 'Little Ivan');
        $this->assertNull($kid->email);
        $this->assertTrue($kid->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_validation_rules(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $post = fn (array $d) => $this->as(User::factory()->organizer()->create())->postJson('/en/administration/users', $d);

        $post([])->assertJsonValidationErrors('name');
        $post(['name' => 'x', 'email' => 'nope'])->assertJsonValidationErrors('email');
        $post(['name' => 'x', 'email' => 'taken@example.com'])->assertJsonValidationErrors('email');
        $post(['name' => str_repeat('a', 256)])->assertJsonValidationErrors('name');
        $post(['name' => 'x', 'phone' => str_repeat('1', 51)])->assertJsonValidationErrors('phone');
        $post(['name' => 'x', 'role' => 'emperor'])->assertJsonValidationErrors('role');
    }

    public function test_organizers_cannot_hand_out_staff_roles_but_administrators_can(): void
    {
        $this->as(User::factory()->organizer()->create())
            ->postJson('/en/administration/users', ['name' => 'Sneaky', 'role' => 'organizer'])->assertJsonValidationErrors('role');
        $this->as(User::factory()->organizer()->create())
            ->postJson('/en/administration/users', ['name' => 'Sneaky', 'role' => 'administrator'])->assertJsonValidationErrors('role');
        $this->assertNull(User::firstWhere('name', 'Sneaky'));

        $this->as(User::factory()->administrator()->create())
            ->post('/en/administration/users', ['name' => 'Helper', 'role' => 'organizer'])->assertRedirect();
        $this->assertSame(Role::Organizer, User::firstWhere('name', 'Helper')->role);
    }

    public function test_organizers_cannot_touch_staff_accounts(): void
    {
        $admin = User::factory()->administrator()->create();
        $organizer = User::factory()->organizer()->create();
        $actor = User::factory()->organizer()->create();

        $this->as($actor)->get("/en/administration/users/{$admin->id}/edit")->assertForbidden();
        $this->as($actor)->putJson("/en/administration/users/{$admin->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->as($actor)->putJson("/en/administration/users/{$organizer->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->as($actor)->deleteJson("/en/administration/users/{$admin->id}")->assertForbidden();
        $this->assertNotSame('Hacked', $admin->fresh()->name);
    }

    public function test_organizers_edit_competitors_and_changing_the_email_requires_verification(): void
    {
        Notification::fake();
        $kid = User::factory()->create(['email' => 'old@example.com']);

        $this->as(User::factory()->organizer()->create())
            ->put("/en/administration/users/{$kid->id}", ['name' => 'Renamed', 'email' => 'new@example.com'])
            ->assertRedirect('/en/administration/users');

        $kid->refresh();
        $this->assertSame('Renamed', $kid->name);
        $this->assertSame('new@example.com', $kid->email);
        $this->assertNull($kid->email_verified_at);
        Notification::assertSentTo($kid, VerifyEmail::class);
    }

    public function test_keeping_the_same_email_does_not_reset_verification(): void
    {
        Notification::fake();
        $kid = User::factory()->create(['email' => 'same@example.com']);

        $this->as(User::factory()->organizer()->create())
            ->put("/en/administration/users/{$kid->id}", ['name' => 'Renamed', 'email' => 'same@example.com'])->assertRedirect();

        $this->assertNotNull($kid->fresh()->email_verified_at);
        Notification::assertNothingSent();
    }

    public function test_delete_is_soft_and_nobody_can_delete_themselves(): void
    {
        $admin = User::factory()->administrator()->create();
        $kid = User::factory()->create();

        $this->as($admin)->delete("/en/administration/users/{$kid->id}")->assertRedirect();
        $this->assertSoftDeleted($kid);

        $this->as($admin)->deleteJson("/en/administration/users/{$admin->id}")->assertUnprocessable()->assertJson(['code' => 'cannot_delete_self']);
        $this->assertNotSoftDeleted($admin);
    }

    public function test_list_flags_which_rows_the_viewer_may_manage(): void
    {
        User::factory()->administrator()->create(['name' => 'Boss']);
        User::factory()->create(['name' => 'Kid']);

        $this->as(User::factory()->organizer()->create())->get('/en/administration/users?search=')->assertInertia(fn (Assert $p) => $p
            ->component('administration/users/Index')
            ->where('roles', ['competitor'])
            ->where('users.data', fn ($rows) => collect($rows)->firstWhere('name', 'Boss')['can_manage'] === false
                && collect($rows)->firstWhere('name', 'Kid')['can_manage'] === true));
    }

    public function test_login_cards_are_issued_in_bulk_as_reusable_tokens(): void
    {
        $kids = User::factory()->count(3)->qrOnly()->create();

        $response = $this->as(User::factory()->organizer()->create())
            ->postJson('/en/administration/login-cards', ['user_ids' => $kids->pluck('id')->all()])
            ->assertCreated()
            ->assertJsonCount(3, 'cards');

        $this->assertStringStartsWith('data:image/svg+xml', $response->json('cards.0.qr'));
        $this->assertSame(3, LoginToken::where('single_use', false)->count());
    }

    public function test_login_card_validation_and_scope(): void
    {
        $actor = User::factory()->organizer()->create();
        $admin = User::factory()->administrator()->create();
        $kid = User::factory()->create();
        $post = fn (array $d) => $this->as($actor)->postJson('/en/administration/login-cards', $d);

        $post([])->assertJsonValidationErrors('user_ids');
        $post(['user_ids' => []])->assertJsonValidationErrors('user_ids');
        $post(['user_ids' => ['nope']])->assertJsonValidationErrors('user_ids.0');
        $post(['user_ids' => [fake()->uuid()]])->assertJsonValidationErrors('user_ids.0');
        $post(['user_ids' => [$kid->id, $kid->id]])->assertJsonValidationErrors('user_ids.1');
        $post(['user_ids' => [$kid->id, $admin->id]])->assertJsonValidationErrors('user_ids');
        $this->assertSame(0, LoginToken::count());
    }
}
