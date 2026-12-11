<?php

namespace Tests\Feature\Race;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

/** The endpoint the browser's Echo client calls to authorize a private channel, with the real Reverb signer. */
class BroadcastAuthTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => 'localhost',
        ]);

        // Channel callbacks were registered on the test (null) driver at boot; register them on this one too.
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');
    }

    private function authorizeChannel(?User $user, string $channel)
    {
        $request = $user ? $this->actingAs($user) : $this;

        return $request->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => "private-{$channel}"]);
    }

    public function test_a_signed_token_is_issued_for_a_visible_competition(): void
    {
        $competition = $this->competition();

        $response = $this->authorizeChannel(User::factory()->create(), "competition.{$competition->id}")->assertOk();

        $this->assertStringStartsWith('test-key:', $response->json('auth'));
    }

    public function test_draft_competitions_are_refused_to_competitors_but_open_to_organizers(): void
    {
        $draft = $this->competition(status: 'inactive');

        $this->authorizeChannel(User::factory()->create(), "competition.{$draft->id}")->assertForbidden();
        $this->authorizeChannel(User::factory()->organizer()->create(), "competition.{$draft->id}")->assertOk();
    }

    public function test_guests_and_other_users_private_channels_are_refused(): void
    {
        $competition = $this->competition();
        $other = User::factory()->create();

        $this->authorizeChannel(null, "competition.{$competition->id}")->assertForbidden();
        $this->authorizeChannel(User::factory()->create(), "App.Models.User.{$other->id}")->assertForbidden();
    }
}
