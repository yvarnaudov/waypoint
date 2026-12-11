<?php

namespace Tests\Feature\Race;

use App\Broadcasting\CompetitionChannel;
use App\Events\CompetitionStatusChanged;
use App\Events\RunFinished;
use App\Events\RunStarted;
use App\Events\ScanRecorded;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\BuildsRaces;
use Tests\TestCase;

class RealtimeEventsTest extends TestCase
{
    use BuildsRaces, RefreshDatabase;

    public function test_starting_a_run_announces_it(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        Event::fake([RunStarted::class]);

        $this->startRun($user, $competition);

        Event::assertDispatched(RunStarted::class, fn ($e) => $e->competitionId === $competition->id && $e->userId === $user->id);
    }

    public function test_a_scan_is_announced_and_the_last_one_also_announces_the_finish(): void
    {
        $competition = $this->competition(checkpoints: 2);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        Event::fake([ScanRecorded::class, RunFinished::class]);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])->assertCreated();
        Event::assertDispatched(ScanRecorded::class, 1);
        Event::assertNotDispatched(RunFinished::class);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 2)->qr_token])->assertCreated();
        Event::assertDispatched(ScanRecorded::class, 2);
        Event::assertDispatched(RunFinished::class, fn ($e) => $e->userId === $user->id);
    }

    public function test_refused_scans_announce_nothing(): void
    {
        $competition = $this->competition();
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        Event::fake([ScanRecorded::class, RunFinished::class]);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 3)->qr_token])->assertUnprocessable();

        Event::assertNothingDispatched();
    }

    public function test_hitting_the_time_limit_announces_the_finish(): void
    {
        $competition = $this->competition(['time_limit_minutes' => 10]);
        $user = $this->registered($competition);
        $device = $this->startRun($user, $competition);
        $user->runs()->first()->update(['started_at' => now()->subMinutes(11)]);
        Event::fake([RunFinished::class]);

        $this->actingAs($user)->withCookie('device', $device)->withCredentials()
            ->postJson('/en/scans', ['token' => $this->checkpoint($competition, 1)->qr_token])->assertUnprocessable();

        Event::assertDispatched(RunFinished::class);
    }

    public function test_status_changes_are_announced(): void
    {
        $competition = $this->competition(status: 'inactive');
        Event::fake([CompetitionStatusChanged::class]);

        $this->actingAs(User::factory()->organizer()->create())
            ->withSession(['auth.password_confirmed_at' => PHP_INT_MAX])
            ->putJson("/en/competitions/{$competition->id}/status", ['status' => 'active'])->assertOk();

        Event::assertDispatched(CompetitionStatusChanged::class, fn ($e) => $e->status === 'active' && $e->competitionId === $competition->id);
    }

    public function test_events_broadcast_ids_only_on_the_private_competition_channel(): void
    {
        $id = fake()->uuid();
        $user = fake()->uuid();

        $cases = [
            [new RunStarted($id, $user), 'run.started', ['competition_id' => $id, 'user_id' => $user]],
            [new ScanRecorded($id, $user), 'scan.recorded', ['competition_id' => $id, 'user_id' => $user]],
            [new RunFinished($id, $user), 'run.finished', ['competition_id' => $id, 'user_id' => $user]],
            [new CompetitionStatusChanged($id, 'finished'), 'status.changed', ['competition_id' => $id, 'status' => 'finished']],
        ];

        foreach ($cases as [$event, $name, $payload]) {
            $this->assertInstanceOf(ShouldBroadcast::class, $event);
            $this->assertSame($name, $event->broadcastAs());
            $this->assertSame($payload, $event->broadcastWith());

            $channels = $event->broadcastOn();
            $this->assertCount(1, $channels);
            $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
            $this->assertSame("private-competition.{$id}", $channels[0]->name);
        }
    }

    public function test_channel_authorization_follows_competition_visibility(): void
    {
        $channel = new CompetitionChannel();
        $competitor = User::factory()->create();
        $organizer = User::factory()->organizer()->create();
        $live = $this->competition();
        $draft = $this->competition(status: 'inactive');

        $this->assertTrue($channel->join($competitor, $live->id));
        $this->assertFalse($channel->join($competitor, $draft->id));
        $this->assertTrue($channel->join($organizer, $draft->id));
        $this->assertFalse($channel->join($competitor, fake()->uuid()));
    }
}
