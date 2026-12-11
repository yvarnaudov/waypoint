<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Enums\RunEnd;
use App\Events\RunFinished;
use App\Models\Competition;
use App\Models\Run;

/**
 * Closes runs whose time limit has passed, even if the runner never scans again.
 *
 * Without this a run is only closed by the first scan that arrives after the deadline, so a kid who simply stops
 * stays "on the course" in the ranking until the organizer ends the whole race. The run ends at its deadline (not at
 * the moment this runs), exactly as a late scan would have ended it, so a scan made before the deadline and uploaded
 * later from an offline queue is still accepted.
 */
class CloseExpiredRuns
{
    /** @return int how many runs were closed */
    public function __invoke(): int
    {
        $closed = 0;

        Competition::query()
            ->where('status', CompetitionStatus::Started)
            ->whereNotNull('time_limit_minutes')
            ->eachById(function (Competition $competition) use (&$closed) {
                $competition->runs()->whereNull('finished_at')->eachById(function (Run $run) use ($competition, &$closed) {
                    $deadline = $run->started_at->copy()->addMinutes($competition->time_limit_minutes);

                    if ($deadline->isFuture()) {
                        return;
                    }

                    // Conditional update: if a scan or an organizer closed the run a moment ago, leave it alone.
                    $updated = Run::whereKey($run->getKey())->whereNull('finished_at')->update(['finished_at' => $deadline, 'finish_reason' => RunEnd::TimeLimit]);

                    if ($updated === 1) {
                        RunFinished::dispatch($competition->id, $run->user_id);
                        $closed++;
                    }
                });
            });

        return $closed;
    }
}
