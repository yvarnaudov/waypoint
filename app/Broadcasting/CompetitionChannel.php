<?php

namespace App\Broadcasting;

use App\Models\Competition;
use App\Models\User;

/** `private-competition.{id}`: anyone who may see the competition may listen to its updates. */
class CompetitionChannel
{
    public function join(User $user, string $competition): bool
    {
        $competition = Competition::find($competition);

        return $competition !== null && $user->can('view', $competition) === true;
    }
}
