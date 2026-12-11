<?php

use App\Broadcasting\CompetitionChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    // UUIDs: compare as strings. An (int) cast would collapse ids that start with the same digits.
    return (string) $user->id === (string) $id;
});

Broadcast::channel('competition.{competition}', CompetitionChannel::class);
