<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Administrators manage everyone. Organizers manage competitor accounts only, so an organizer can never
 * promote themselves, edit an administrator, or mint a login QR for a more powerful account.
 */
class UserPolicy
{
    public function manage(User $actor, User $target): bool
    {
        return $actor->isAdmin() || ($actor->isOrganizer() && $target->role === Role::Competitor);
    }
}
