<?php

namespace App\Actions;

use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\User;

class RevealHint
{
    /**
     * Records that the runner paid points to read a checkpoint's extra hint. Idempotent: revealing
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
        if ($checkpoint->hint === null || $checkpoint->hint === '') {
            throw new ScanRejected(ScanFailure::NoHint);
        }
        if ($run->scans()->where('checkpoint_id', $checkpoint->id)->exists()) {
            throw new ScanRejected(ScanFailure::AlreadyScanned);
        }
        if (! $competition->type->rules()->revealsClue($run, $checkpoint)) {
            throw new ScanRejected(ScanFailure::ClueNotUnlocked);
        }

        $run->hintReveals()->firstOrCreate(
            ['checkpoint_id' => $checkpoint->id],
            ['revealed_at' => now()],
        );

        return $checkpoint;
    }
}
