<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Enums\ScanFailure;
use App\Events\CompetitorsChanged;
use App\Exceptions\ScanRejected;
use App\Models\Competition;
use App\Models\User;

class RegisterForCompetition
{
    /**
     * Idempotent: registering twice is a no-op.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $user, Competition $competition): void
    {
        $open = $competition->status === CompetitionStatus::Active
            && ($competition->registration_closes_at === null || $competition->registration_closes_at->isFuture());

        if (! $open) {
            throw new ScanRejected(ScanFailure::RegistrationClosed);
        }

        $user->joinOrganization($competition->organization_id);

        $changes = $competition->competitors()->syncWithoutDetaching([
            $user->getKey() => ['registered_at' => now()],
        ]);

        if ($changes['attached'] !== []) {
            CompetitorsChanged::dispatch($competition->id);
        }
    }
}
