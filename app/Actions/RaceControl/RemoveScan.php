<?php

namespace App\Actions\RaceControl;

use App\Enums\RunEnd;
use App\Exceptions\ScanRejected;
use App\Models\Run;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RemoveScan
{
    use CorrectsRuns;

    /**
     * Deletes a scan (a mis-scan, or one made for a runner who cheated). A run that was finished by completing the
     * course is reopened so the runner can carry on. A run closed for any other reason stays closed: the time limit,
     * a DNF, the end of the race, or an organizer's "finish run" (a kid who gave up must not be sent back out because
     * a mis-scan was tidied up).
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, Scan $scan, string $note): void
    {
        $this->guardCorrectable($run);

        DB::transaction(function () use ($organizer, $run, $scan, $note) {
            $checkpoint = $scan->checkpoint;
            $scan->delete();

            if ($this->closedByCompletingTheCourse($run) && $this->mayGoBackOnCourse($run)) {
                $run->reopen();
            }

            $this->audit($organizer, $run, 'remove_scan', $note, $checkpoint);
            $this->announce($run);
        });
    }

    private function closedByCompletingTheCourse(Run $run): bool
    {
        // Null: closed before the reason was recorded. Then it is judged as before, by the time limit alone.
        return $run->isFinished() && ! $run->isDisqualified()
            && in_array($run->finish_reason, [RunEnd::Course, null], true);
    }
}
