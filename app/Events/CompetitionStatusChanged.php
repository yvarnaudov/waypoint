<?php

namespace App\Events;

class CompetitionStatusChanged extends CompetitionEvent
{
    public function __construct(string $competitionId, public readonly string $status)
    {
        parent::__construct($competitionId);
    }

    public function broadcastAs(): string
    {
        return 'status.changed';
    }

    public function broadcastWith(): array
    {
        return [...parent::broadcastWith(), 'status' => $this->status];
    }
}
