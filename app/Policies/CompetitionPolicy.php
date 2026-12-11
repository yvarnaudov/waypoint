<?php

namespace App\Policies;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CompetitionPolicy
{
    /** Draft (`inactive`) competitions are invisible to everyone except organizers. */
    public function view(User $user, Competition $competition): Response|bool
    {
        if ($competition->status !== CompetitionStatus::Inactive || $user->isOrganizer()) {
            return true;
        }

        return Response::denyAsNotFound();
    }

    public function manage(User $user): bool
    {
        return $user->isOrganizer();
    }

    public function changeStatus(User $user, Competition $competition): bool
    {
        return $user->isOrganizer();
    }
}
