<?php

namespace App\Actions\RaceControl;

use App\Exceptions\ScanRejected;
use App\Models\Run;
use App\Models\User;

class ResetDevice
{
    use CorrectsRuns;

    /**
     * Frees a run from the phone it was bound to, so the runner's next scan binds it to whatever phone they are
     * holding now (a new phone, another browser, a dead battery and a borrowed handset). Scans are untouched.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, string $note): void
    {
        $this->guardCorrectable($run);

        $run->update(['device_token' => null]);

        $this->audit($organizer, $run, 'reset_device', $note);
    }
}
