<?php

namespace App\Actions\RaceControl;

use App\Enums\CompetitionStatus;
use App\Enums\ScanFailure;
use App\Events\RunFinished;
use App\Events\ScanRecorded;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\User;

/** Shared by the organizer's race-control actions: the guard, the audit trail, and the announcements. */
trait CorrectsRuns
{
    /** Results can be corrected while a race is live or after it has finished, never before or on a draft. */
    private function guardCorrectable(Run $run): void
    {
        $status = $run->competition->status;

        if ($status !== CompetitionStatus::Started && $status !== CompetitionStatus::Finished) {
            throw new ScanRejected(ScanFailure::RunNotCorrectable);
        }
    }

    /** The runner could carry on if their run were open: the race is live, the course not done, time not up. */
    private function mayGoBackOnCourse(Run $run): bool
    {
        $competition = $run->competition;
        $deadline = $run->deadline();

        return $competition->status === CompetitionStatus::Started
            && ! $competition->type->rules()->isComplete($run)
            && ($deadline === null || now()->lessThan($deadline));
    }

    private function audit(User $organizer, Run $run, string $action, string $note, ?Checkpoint $checkpoint = null): void
    {
        $run->corrections()->create([
            'user_id' => $organizer->id,
            'action' => $action,
            'checkpoint_id' => $checkpoint?->id,
            'note' => $note,
            'created_at' => now(),
        ]);
    }

    /** Tells every screen on the competition's channel to refresh. */
    private function announce(Run $run, bool $finished = false): void
    {
        ScanRecorded::dispatch($run->competition_id, $run->user_id);

        if ($finished) {
            RunFinished::dispatch($run->competition_id, $run->user_id);
        }
    }
}
