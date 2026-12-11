<?php

namespace App\Events;

/** Someone joined or left a competition's list of registered runners. Pages reload that list (names only). */
class CompetitorsChanged extends CompetitionEvent
{
    public function broadcastAs(): string
    {
        return 'competitors.changed';
    }

    public function broadcastWith(): array
    {
        return [...parent::broadcastWith(), 'competitors' => true];
    }
}
