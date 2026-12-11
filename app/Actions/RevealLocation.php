<?php

namespace App\Actions;

use App\Enums\LocationVisibility;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\User;

class RevealLocation
{
    /**
     * Records that the runner paid points to see where a checkpoint is. Idempotent: revealing
     * twice costs once. The penalty itself is applied when the checkpoint is scanned.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $user, Checkpoint $checkpoint): Checkpoint
    {
        $competition = $checkpoint->competition;

        if (! $competition->isStarted()) {
            throw new ScanRejected(ScanFailure::CompetitionNotStarted);
        }

        $run = Run::where('competition_id', $competition->id)->where('user_id', $user->id)->first();
        if ($run === null) {
            throw new ScanRejected(ScanFailure::RunNotStarted);
        }
        if ($run->isFinished()) {
            throw new ScanRejected(ScanFailure::RunFinished);
        }
        if ($competition->location_visibility === LocationVisibility::Never) {
            throw new ScanRejected(ScanFailure::LocationNeverShown);
        }
        if ($competition->location_visibility !== LocationVisibility::OnRequest) {
            throw new ScanRejected(ScanFailure::LocationAlwaysVisible);
        }
        if ($run->scans()->where('checkpoint_id', $checkpoint->id)->exists()) {
            throw new ScanRejected(ScanFailure::AlreadyScanned);
        }
        if (! $competition->type->rules()->revealsClue($run, $checkpoint)) {
            throw new ScanRejected(ScanFailure::ClueNotUnlocked);
        }

        $run->locationReveals()->firstOrCreate(
            ['checkpoint_id' => $checkpoint->id],
            ['revealed_at' => now()],
        );

        return $checkpoint;
    }
}
