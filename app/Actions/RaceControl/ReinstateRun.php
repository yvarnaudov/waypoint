<?php

namespace App\Actions\RaceControl;

use App\Enums\CompetitionStatus;
use App\Enums\RunEnd;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Run;
use App\Models\User;

class ReinstateRun
{
    use CorrectsRuns;

    /**
     * Undoes a disqualification. While the race is live and the course is not complete the runner goes back out.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, string $note): void
    {
        $this->guardCorrectable($run);

        if (! $run->isDisqualified()) {
            throw new ScanRejected(ScanFailure::NotDisqualified);
        }

        // Only a run the DNF itself closed goes back out (null: closed before the reason was recorded). A runner who
        // had finished, run out of time or been finished by an organizer before the DNF stays finished.
        $closedByDnf = in_array($run->finish_reason, [RunEnd::Disqualified, null], true);
        $reopen = $closedByDnf && $this->mayGoBackOnCourse($run);

        $run->update([
            'disqualified_at' => null,
            'disqualified_reason' => null,
            ...($reopen ? ['finished_at' => null, 'finish_reason' => null] : []),
            // Closed by the DNF but no way back: say why it is closed now that it is no longer a DNF.
            ...(! $reopen && $run->finish_reason === RunEnd::Disqualified ? ['finish_reason' => $this->whyItStaysClosed($run)] : []),
        ]);

        $this->audit($organizer, $run, 'reinstate', $note);
        $this->announce($run);
    }

    private function whyItStaysClosed(Run $run): RunEnd
    {
        if ($run->competition->status !== CompetitionStatus::Started) {
            return RunEnd::RaceClosed;
        }

        return $run->competition->type->rules()->isComplete($run) ? RunEnd::Course : RunEnd::TimeLimit;
    }
}
