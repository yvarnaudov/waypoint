<?php

namespace App\Competitions\Rules;

use App\Enums\ScanFailure;
use App\Models\Checkpoint;
use App\Models\Run;
use Carbon\CarbonInterface;

/**
 * Everything that differs between competition types. The scan action, progress
 * and ranking depend only on this interface.
 */
interface CompetitionRules
{
    /** Type-specific scan guard. Null means the scan is allowed. */
    public function scanFailure(Run $run, Checkpoint $checkpoint): ?ScanFailure;

    /** Whether the runner may already see this checkpoint's clue (and, per settings, location). */
    public function revealsClue(Run $run, Checkpoint $checkpoint): bool;

    /**
     * The earliest moment this checkpoint can honestly have been scanned, given the course rules, or null when the
     * rules imply none. A scan claiming an earlier time (from a phone's own clock, on an offline upload) is moved up.
     */
    public function notBefore(Run $run, Checkpoint $checkpoint): ?CarbonInterface;

    /** Whether the run has cleared everything it needs to. */
    public function isComplete(Run $run): bool;
}
