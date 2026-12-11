<?php

namespace App\Events;

class RunStarted extends CompetitionEvent
{
    public function __construct(string $competitionId, public readonly string $userId)
    {
        parent::__construct($competitionId);
    }

    public function broadcastAs(): string
    {
        return 'run.started';
    }

    public function broadcastWith(): array
    {
        return [...parent::broadcastWith(), 'user_id' => $this->userId];
    }
}
