<?php

namespace App\Actions\RaceControl;

use App\Enums\RunEnd;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Run;
use App\Models\User;

class DisqualifyRun
{
    use CorrectsRuns;

    /**
     * Marks a runner DNF: ranked after everyone else, and their run is closed. Scans are kept for the record.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, string $reason): void
    {
        $this->guardCorrectable($run);

        if ($run->isDisqualified()) {
            throw new ScanRejected(ScanFailure::AlreadyDisqualified);
        }

        $run->update([
            'disqualified_at' => now(),
            'disqualified_reason' => $reason,
            // A run that was already closed keeps its end and its reason; only an open one is closed by the DNF.
            ...($run->isFinished() ? [] : ['finished_at' => now(), 'finish_reason' => RunEnd::Disqualified]),
        ]);

        $this->audit($organizer, $run, 'disqualify', $reason);
        $this->announce($run, finished: true);
    }
}
