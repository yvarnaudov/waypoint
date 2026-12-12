<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Support\CurrentOrganization;

/**
 * Administrators manage everyone in their organization. Organizers manage competitor accounts only, so an organizer
 * can never promote themselves, edit an administrator, or mint a login QR for a more powerful account.
 *
 * Managing an account (its name, email, login QR codes, deleting it) reaches every organization it belongs to, so the
 * actor must be allowed this in each one of them. Otherwise an organizer of one club could take over the account of an
 * administrator of another just by having them as a runner.
 */
class UserPolicy
{
    /**
     * The account itself: name, email, phone, login QR codes, deleting it. Reaches every organization it belongs to.
     */
    public function manage(User $actor, User $target): bool
    {
        if ($target->organizations->isEmpty()) {
            return $actor->is_platform_admin;
        }

        return $target->organizations->every(fn ($organization) => $this->managesIn($actor, $organization->pivot));
    }

    /**
     * Their place in the organization being worked in: the role there, or removing them from it. Nothing outside that
     * organization changes, so the same rules apply as for its own accounts whatever else the person belongs to.
     */
    public function manageMembership(User $actor, User $target): bool
    {
        $membership = $target->organizations->firstWhere('id', app(CurrentOrganization::class)->get()?->getKey())?->pivot;

        return $membership !== null && $this->managesIn($actor, $membership);
    }

    private function managesIn(User $actor, Membership $membership): bool
    {
        return $actor->isAdminOf($membership->organization_id)
            || ($actor->isOrganizerOf($membership->organization_id) && $membership->role === Role::Competitor);
    }
}
