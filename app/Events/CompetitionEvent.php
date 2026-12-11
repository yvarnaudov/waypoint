<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for everything pushed to a competition's channel. Payloads carry ids only: clients re-fetch
 * through the normal endpoints, so authorization and clue-hiding stay in one place.
 *
 * Broadcasts are queued, so a Reverb outage can never make a scan fail. They are dispatched only after
 * the surrounding database transaction commits.
 */
abstract class CompetitionEvent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly string $competitionId)
    {
    }

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("competition.{$this->competitionId}")];
    }

    /** Event name as received by the client, e.g. `.scan.recorded`. */
    abstract public function broadcastAs(): string;

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['competition_id' => $this->competitionId];
    }
}
