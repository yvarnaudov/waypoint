<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Enums\RunEnd;
use App\Enums\ScanFailure;
use App\Events\CompetitionStatusChanged;
use App\Exceptions\ScanRejected;
use App\Models\Competition;
use Illuminate\Support\Facades\DB;

/**
 * The manual lifecycle: inactive <-> active -> started -> finished.
 *
 * A start can be undone (started -> active) as long as nobody has started a run: pressing "start" by mistake, with
 * the kids still lining up, must not be final. Once a single run exists the race can only be finished.
 */
class ChangeCompetitionStatus
{
    private const ALLOWED = [
        'inactive' => ['active'],
        'active' => ['inactive', 'started'],
        'started' => ['finished', 'active'],
        'finished' => [],
    ];

    /**
     * Where the competition can go from here, for the buttons the organizer sees.
     *
     * @return list<string>
     */
    public static function transitionsFor(Competition $competition): array
    {
        return array_values(array_filter(
            self::ALLOWED[$competition->status->value],
            fn (string $to) => ! self::isUndoingTheStart($competition, $to) || ! $competition->runs()->exists(),
        ));
    }

    /**
     * @throws ScanRejected
     */
    public function __invoke(Competition $competition, CompetitionStatus $to): Competition
    {
        DB::transaction(function () use ($competition, $to) {
            // Locked so a runner pressing "start" cannot slip a run in while the start is being undone (StartRun
            // takes a shared lock on the same row), and two organizers cannot both move it.
            $current = Competition::whereKey($competition->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($to->value, self::ALLOWED[$current->status->value], true)) {
                throw new ScanRejected(ScanFailure::InvalidStatusChange);
            }

            if ($to === CompetitionStatus::Started && ! $current->checkpoints()->exists()) {
                throw new ScanRejected(ScanFailure::NoCheckpoints);
            }

            if (self::isUndoingTheStart($current, $to) && $current->runs()->exists()) {
                throw new ScanRejected(ScanFailure::RaceUnderway);
            }

            $competition->status = $to;

            if ($to === CompetitionStatus::Started) {
                $competition->started_at = now();
            }
            if (self::isUndoingTheStart($current, $to)) {
                $competition->started_at = null; // a mass start must use the real start time, not the mistaken one
            }

            $competition->save();

            if ($to === CompetitionStatus::Finished) {
                // Anyone still on the course is closed out; their scans stay.
                $competition->runs()->whereNull('finished_at')->update(['finished_at' => now(), 'finish_reason' => RunEnd::RaceClosed]);
            }

            CompetitionStatusChanged::dispatch($competition->id, $to->value);
        });

        return $competition;
    }

    private static function isUndoingTheStart(Competition $competition, CompetitionStatus|string $to): bool
    {
        $to = $to instanceof CompetitionStatus ? $to : CompetitionStatus::from($to);

        return $competition->status === CompetitionStatus::Started && $to === CompetitionStatus::Active;
    }
}
