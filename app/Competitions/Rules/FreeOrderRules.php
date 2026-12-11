<?php

namespace App\Competitions\Rules;

use App\Enums\ScanFailure;
use App\Models\Checkpoint;
use App\Models\Run;

/** All checkpoints are visible from the start and can be scanned in any order. */
class FreeOrderRules extends BaseRules
{
    public function scanFailure(Run $run, Checkpoint $checkpoint): ?ScanFailure
    {
        return null;
    }

    public function revealsClue(Run $run, Checkpoint $checkpoint): bool
    {
        return true;
    }
}
