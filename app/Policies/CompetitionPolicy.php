<?php

namespace App\Policies;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CompetitionPolicy
{
    /**
     * Only members of the competition's organization see it, and drafts (`inactive`) only its organizers. Anyone else
     * gets a 404, so nobody learns that a competition of another organization exists.
     */
    public function view(User $user, Competition $competition): Response|bool
    {
        $visible = $competition->status === CompetitionStatus::Inactive
            ? $user->isOrganizerOf($competition->organization_id)
            : $user->belongsToOrganization($competition->organization_id);

        return $visible ?: Response::denyAsNotFound();
    }

    /** Without a competition (creating one): organizers of the organization being worked in. */
    public function manage(User $user, ?Competition $competition = null): bool
    {
        return $competition === null ? $user->isOrganizer() : $user->isOrganizerOf($competition->organization_id);
    }

    public function changeStatus(User $user, Competition $competition): bool
    {
        return $user->isOrganizerOf($competition->organization_id);
    }
}
