<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Competition;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class GuestJoinTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    private const TOKEN = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUV'; // 48 characters

    private function open(array $state = []): Competition
    {
        return $this->competition(['guest_token' => self::TOKEN, ...$state], status: 'active');
    }

    private function organizer(): static
    {
        return $this->actingAs(User::factory()->organizer()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX]);
    }

    public function test_the_join_page_shows_a_random_nickname_and_creates_nobody(): void
    {
        $competition = $this->open(['name' => 'Spring cup']);

        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p
            ->component('auth/Join')
            ->where('competition.name', 'Spring cup')
            ->where('state', 'open')
            ->where('suggestion', fn ($name) => (bool) preg_match('/^\p{L}+ \d{2}$/u', $name)));

        $this->assertSame(0, User::count());
        $this->assertSame(0, $competition->competitors()->count());
    }

    public function test_unknown_malformed_and_switched_off_links_are_not_found(): void
    {
        $this->open();
        $this->competition(['name' => 'Off'], status: 'active'); // guest join never turned on

        $this->get('/en/join/'.str_repeat('z', 48))->assertNotFound();
        $this->get('/en/join/short')->assertNotFound();
        $this->post('/en/join/'.str_repeat('z', 48), ['name' => 'Fox 12'])->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_joining_creates_a_signed_in_guest_registered_for_the_race(): void
    {
        $competition = $this->open();

        $this->post('/en/join/'.self::TOKEN, ['name' => '  Brave   Fox '])->assertRedirect(route('competitions.show', $competition));

        $guest = User::firstOrFail();
        $this->assertSame('Brave Fox', $guest->name);
        $this->assertNull($guest->email);
        $this->assertSame('competitor', $guest->role->value);
        $this->assertSame($competition->id, $guest->guest_of_competition_id);
        $this->assertTrue($competition->competitors()->whereKey($guest->id)->exists());
        $this->assertAuthenticatedAs($guest);
    }

    public function test_a_nickname_is_required_and_kept_short(): void
    {
        $this->open();

        $this->post('/en/join/'.self::TOKEN, [])->assertSessionHasErrors('name');
        $this->post('/en/join/'.self::TOKEN, ['name' => 'A'])->assertSessionHasErrors('name');
        $this->post('/en/join/'.self::TOKEN, ['name' => str_repeat('a', 31)])->assertSessionHasErrors('name');
        $this->assertSame(0, User::count());
    }

    public function test_guests_cannot_join_once_registration_is_closed(): void
    {
        $this->competition(['guest_token' => self::TOKEN], status: 'started');

        $this->post('/en/join/'.self::TOKEN, ['name' => 'Fox 12'])->assertSessionHasErrors('race');
        $this->assertSame(0, User::count());
    }

    public function test_the_guest_limit_caps_how_many_accounts_a_link_can_create(): void
    {
        $this->open(['guest_limit' => 2]);

        $this->post('/en/join/'.self::TOKEN, ['name' => 'Fox 11'])->assertRedirect();
        $this->post('/en/logout');
        $this->post('/en/join/'.self::TOKEN, ['name' => 'Fox 22'])->assertRedirect();
        $this->post('/en/logout');
        $this->post('/en/join/'.self::TOKEN, ['name' => 'Fox 33'])->assertSessionHasErrors('race');

        $this->assertSame(2, User::count());
        $this->get('/en/join/'.self::TOKEN)->assertInertia(fn (Assert $p) => $p->where('state', 'full'));
    }

    public function test_a_signed_in_user_just_registers_without_a_new_account(): void
    {
        $competition = $this->open();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/en/join/'.self::TOKEN)->assertRedirect(route('competitions.show', $competition));

        $this->assertSame(1, User::count());
        $this->assertTrue($competition->competitors()->whereKey($user->id)->exists());
        $this->assertNull($user->fresh()->guest_of_competition_id);
    }

    public function test_on_a_multi_tenant_site_a_join_link_brings_people_into_the_race_organization_as_runners(): void
    {
        config(['tenancy.multi' => true]);
        $club = Organization::factory()->create();
        $competition = $this->open(['organization_id' => $club->id]);
        $organizerElsewhere = User::factory()->organizer(Organization::factory()->create())->create();

        $this->actingAs($organizerElsewhere)->post('/en/join/'.self::TOKEN)->assertRedirect(route('competitions.show', $competition));
        $this->post('/en/logout');
        $this->post('/en/join/'.self::TOKEN, ['name' => 'Brave Fox'])->assertRedirect();

        $this->assertSame(Role::Competitor, $organizerElsewhere->fresh()->roleIn($club));
        $this->assertSame(Role::Competitor, User::firstWhere('name', 'Brave Fox')->roleIn($club));
    }

    public function test_organizers_turn_the_link_on_replace_it_limit_it_and_turn_it_off(): void
    {
        $competition = $this->competition(status: 'active');
        $put = fn (array $data) => $this->organizer()->put("/en/administration/competitions/{$competition->id}/guest-join", $data);

        $put(['action' => 'enable'])->assertRedirect();
        $token = $competition->fresh()->guest_token;
        $this->assertSame(48, strlen($token));

        $put(['action' => 'enable']); // idempotent: keeps the link people already have
        $this->assertSame($token, $competition->fresh()->guest_token);

        $put(['action' => 'regenerate']);
        $this->assertNotSame($token, $competition->fresh()->guest_token);

        $put(['action' => 'limit', 'guest_limit' => 25]);
        $this->assertSame(25, $competition->fresh()->guest_limit);
        $put(['action' => 'limit', 'guest_limit' => 0])->assertSessionHasErrors('guest_limit');

        $put(['action' => 'disable']);
        $this->assertNull($competition->fresh()->guest_token);
    }

    public function test_only_organizers_manage_the_link_and_the_edit_page_exposes_it(): void
    {
        $competition = $this->open();

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->put("/en/administration/competitions/{$competition->id}/guest-join", ['action' => 'disable'])->assertForbidden();
        $this->assertSame(self::TOKEN, $competition->fresh()->guest_token);

        $this->organizer()->get("/en/administration/competitions/{$competition->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->where('guest_join.enabled', true)
            ->where('guest_join.url', fn ($url) => str_ends_with($url, '/join/'.self::TOKEN))
            ->where('guest_join.qr', fn ($qr) => str_starts_with($qr, 'data:image/svg+xml')));
    }
}
