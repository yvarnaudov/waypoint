<?php

namespace App\Actions\RaceControl;

use App\Enums\RunEnd;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\Scan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** An organizer records a checkpoint the runner reached but could not scan (dead phone, torn QR code). */
class AddManualScan
{
    use CorrectsRuns;

    /**
     * Ignores the course order on purpose: the organizer saw the runner there.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $organizer, Run $run, Checkpoint $checkpoint, string $note, ?Carbon $at = null): Scan
    {
        $this->guardCorrectable($run);

        if ($run->scans()->where('checkpoint_id', $checkpoint->id)->exists()) {
            throw new ScanRejected(ScanFailure::AlreadyScanned);
        }

        return DB::transaction(function () use ($organizer, $run, $checkpoint, $note, $at) {
            $revealed = $run->locationReveals()->where('checkpoint_id', $checkpoint->id)->exists();
            $hinted = $run->hintReveals()->where('checkpoint_id', $checkpoint->id)->exists();

            $scan = $run->scans()->create([
                'checkpoint_id' => $checkpoint->id,
                'scanned_at' => $at ?? now(),
                'points_awarded' => $run->competition->pointsFor($checkpoint, $revealed, $hinted),
                'location_revealed' => $revealed,
                'hint_revealed' => $hinted,
                'manual' => true,
            ]);

            $finished = false;
            if (! $run->isFinished() && ! $run->isDisqualified() && $run->competition->type->rules()->isComplete($run)) {
                $run->close($scan->scanned_at, RunEnd::Course);
                $finished = true;
            }

            $this->audit($organizer, $run, 'add_scan', $note, $checkpoint);
            $this->announce($run, $finished);

            return $scan;
        });
    }
}
