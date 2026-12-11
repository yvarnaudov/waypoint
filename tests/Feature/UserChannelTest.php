<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class UserChannelTest extends TestCase
{
    use RefreshDatabase;

    /** Regression: ids are UUIDs, and an (int) cast made "1234-aaaa" and "1234-bbbb" the same user. */
    public function test_a_user_channel_only_admits_that_exact_user(): void
    {
        $me = User::factory()->create(['id' => '12345678-aaaa-4aaa-8aaa-aaaaaaaaaaaa']);
        $other = User::factory()->create(['id' => '12345678-bbbb-4bbb-8bbb-bbbbbbbbbbbb']);

        $callback = Broadcast::driver('null') instanceof NullBroadcaster
            ? collect(Broadcast::driver('null')->getChannels())->get('App.Models.User.{id}')
            : null;
        $this->assertNotNull($callback);

        $this->assertTrue($callback($me, $me->id));
        $this->assertFalse($callback($me, $other->id));
    }
}
