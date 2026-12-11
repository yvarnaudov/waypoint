<?php

namespace App\Actions\RaceControl;

use App\Enums\RunEnd;
use App\Exceptions\ScanRejected;
use App\Models\Run;
use App\Models\User;

class FinishRun
{
    use CorrectsRuns;

    /**
     * Ends a runner's run now, keeping their scans (for example a kid who gave up, or a runner who is back at base).
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, string $note): void
    {
        $this->guardCorrectable($run);

        if (! $run->isFinished()) {
            $run->close(now(), RunEnd::Organizer);
        }

        $this->audit($organizer, $run, 'finish', $note);
        $this->announce($run, finished: true);
    }
}
