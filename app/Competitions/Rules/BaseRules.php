<?php

namespace App\Competitions\Rules;

use App\Models\Checkpoint;
use App\Models\Run;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What every competition type shares. */
abstract class BaseRules implements CompetitionRules
{
    public function notBefore(Run $run, Checkpoint $checkpoint): ?CarbonInterface
    {
        return null;
    }

    public function isComplete(Run $run): bool
    {
        return $run->scans()->count() >= $run->competition->checkpoints()->count();
    }

    /**
     * Ids of the checkpoints this run has scanned. Callers that already hold the run's scans (progress checks every
     * checkpoint) set the relation first, so this costs no query per checkpoint.
     *
     * @return Collection<int, string>
     */
    protected function scannedIds(Run $run): Collection
    {
        return $run->relationLoaded('scans') ? $run->scans->pluck('checkpoint_id') : $run->scans()->pluck('checkpoint_id');
    }
}
