<?php

namespace App\Competitions\Rules;

use App\Enums\ScanFailure;
use App\Models\Checkpoint;
use App\Models\Run;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Checkpoints must be scanned in `order`; the next clue appears only after the previous scan. */
class SequentialRules extends BaseRules
{
    public function scanFailure(Run $run, Checkpoint $checkpoint): ?ScanFailure
    {
        $missing = $checkpoint->competition->checkpoints()
            ->where('order', '<', $checkpoint->order)
            ->whereNotIn('id', $this->scannedIds($run))
            ->exists();

        return $missing ? ScanFailure::PreviousCheckpointsMissing : null;
    }

    /**
     * Not before the checkpoints that come earlier on the course: the clue for this one only appeared once they were
     * found. Organizer-added scans do not count, because their time is the organizer's estimate.
     */
    public function notBefore(Run $run, Checkpoint $checkpoint): ?CarbonInterface
    {
        $latest = $run->scans()
            ->where('manual', false)
            ->whereHas('checkpoint', fn ($q) => $q->where('order', '<', $checkpoint->order))
            ->max('scanned_at');

        return $latest === null ? null : Carbon::parse($latest);
    }

    /**
     * Everything up to and including the first checkpoint not yet scanned (the target of the next scan).
     *
     * Counted by which checkpoints were scanned, not how many: an organizer may add a scan out of order (the runner was
     * seen at CP3 with a dead phone), and that must not unlock CP2's clue before CP1 has been found.
     */
    public function revealsClue(Run $run, Checkpoint $checkpoint): bool
    {
        $scanned = $this->scannedIds($run)->flip();

        // The run's competition and its checkpoints are loaded once and then reused for every checkpoint.
        $next = $run->competition->checkpoints->first(fn (Checkpoint $c) => ! $scanned->has($c->id));

        return $next === null || $checkpoint->order <= $next->order;
    }
}
