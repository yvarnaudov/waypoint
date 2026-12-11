<?php

namespace App\Actions;

use App\Enums\ScanFailure;
use App\Events\RunStarted;
use App\Enums\StartMode;
use App\Exceptions\ScanRejected;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StartRun
{
    /**
     * Creates the runner's run and binds it to a device. A device that already holds a token
     * (cookie) keeps it, so one phone has one identity across competitions.
     *
     * In `mass` start mode the clock is the competition's shared `started_at`; otherwise it starts now.
     *
     * @throws ScanRejected
     */
    public function __invoke(User $user, Competition $competition, ?string $deviceToken): Run
    {
        // A shared lock on the competition: many runners can start at once, but not while an organizer is undoing
        // the start (ChangeCompetitionStatus locks the row for update), so no run can appear in a race that is no
        // longer live.
        return DB::transaction(function () use ($user, $competition, $deviceToken) {
            $competition = Competition::whereKey($competition->getKey())->sharedLock()->firstOrFail();

            if (! $competition->isStarted()) {
                throw new ScanRejected(ScanFailure::CompetitionNotStarted);
            }

            if (! $competition->competitors()->whereKey($user->getKey())->exists()) {
                throw new ScanRejected(ScanFailure::NotRegistered);
            }

            $startedAt = $competition->start_mode === StartMode::Mass
                ? ($competition->started_at ?? now())
                : now();

            try {
                // A savepoint, so a duplicate start leaves the outer transaction usable (PostgreSQL would abort it).
                $run = DB::transaction(fn () => Run::create([
                    'competition_id' => $competition->id,
                    'user_id' => $user->id,
                    'started_at' => $startedAt,
                    'device_token' => $deviceToken ?: (string) Str::uuid(),
                ]));
            } catch (UniqueConstraintViolationException) {
                throw new ScanRejected(ScanFailure::AlreadyStarted);
            }

            RunStarted::dispatch($competition->id, $user->id);

            return $run;
        });
    }
}
