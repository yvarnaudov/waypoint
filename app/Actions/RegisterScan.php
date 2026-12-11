<?php

namespace App\Actions;

use App\Competitions\Rules\CompetitionRules;
use App\Enums\CompetitionStatus;
use App\Enums\RunEnd;
use App\Enums\ScanFailure;
use App\Events\RunFinished;
use App\Events\ScanRecorded;
use App\Exceptions\ScanRejected;
use App\Models\Checkpoint;
use App\Models\Run;
use App\Models\Scan;
use App\Models\User;
use App\Support\Geo;
use App\Support\Position;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Records a checkpoint scan after running the guard chain from SPEC.md §5.5.
 * Each guard throws ScanRejected carrying a typed ScanFailure.
 *
 * A scan normally happens "now". A scan queued on a phone without signal is uploaded later with the time it was
 * made; it goes through the same guards, judged at that time rather than at upload time.
 */
class RegisterScan
{
    /**
     * @param  Carbon|null  $scannedAt  when the phone scanned, for a scan uploaded later (offline queue)
     * @param  string|null  $clientId  the phone's id for this scan; re-sending it returns the original scan
     * @param  Position|null  $position  where the phone was; required, and checked, only when the competition has a geofence
     *
     * @throws ScanRejected
     */
    public function __invoke(User $user, Checkpoint $checkpoint, ?string $deviceToken, ?Carbon $scannedAt = null, ?string $clientId = null, ?Position $position = null): Scan
    {
        $received = now();
        $replay = $scannedAt !== null;
        $claimed = $this->scanTime($scannedAt, $received);

        try {
            $result = DB::transaction(fn () => $this->record($user, $checkpoint, $deviceToken, $claimed, $received, $replay, $clientId, $position));
        } catch (UniqueConstraintViolationException) {
            // Belt and braces: the run row is locked, so only a request that slipped past the lock gets here.
            // Same client id: it is the same scan, sent twice at once. Otherwise someone else recorded this checkpoint.
            $existing = $clientId === null ? null : Scan::where('client_id', $clientId)
                ->whereHas('run', fn ($q) => $q->where('competition_id', $checkpoint->competition_id)->where('user_id', $user->id))
                ->first();

            return $existing ?? throw new ScanRejected(ScanFailure::AlreadyScanned);
        }

        if ($result instanceof ScanFailure) {
            throw new ScanRejected($result);
        }

        return $result;
    }

    /**
     * The guard chain and the write, in one transaction with the run's row locked: two scans from the same run (a
     * double tap, a retry racing the original, the last two checkpoints of a free-order race) are judged one after the
     * other, so neither can slip past "already scanned" or miss that the course is now complete.
     *
     * Returns a failure instead of throwing when the run must still be closed (time limit): throwing would roll that back.
     *
     * @throws ScanRejected
     */
    private function record(User $user, Checkpoint $checkpoint, ?string $deviceToken, Carbon $at, Carbon $received, bool $replay, ?string $clientId, ?Position $position): Scan|ScanFailure
    {
        $competition = $checkpoint->competition;
        $run = Run::where('competition_id', $competition->id)->where('user_id', $user->id)->lockForUpdate()->first();

        // The phone may not have heard our answer and sends the same scan again. Same answer, nothing recorded twice.
        if ($clientId !== null && $run !== null && ($existing = $run->scans()->where('client_id', $clientId)->first())) {
            return $existing;
        }

        // A race the organizer has already closed still accepts scans that were made while it was live.
        $open = $competition->status === CompetitionStatus::Started
            || ($replay && $competition->status === CompetitionStatus::Finished);
        $this->guard($open, ScanFailure::CompetitionNotStarted);
        $this->guard($competition->competitors()->whereKey($user->getKey())->exists(), ScanFailure::NotRegistered);

        $this->guard($run !== null, ScanFailure::RunNotStarted);
        $run->setRelation('competition', $competition);
        $rules = $competition->type->rules();

        // A claimed time before the start is refused outright (a broken or rigged clock), before any adjustment.
        $this->guard($at->greaterThanOrEqualTo($run->started_at), ScanFailure::InvalidScanTime);
        $at = $this->notBeforeItWasPossible($run, $checkpoint, $rules, $at);

        $this->guard(! $run->isFinished() || $this->madeBeforeRunClosed($run, $at, $replay), ScanFailure::RunFinished);

        $this->guard(! $run->scans()->where('checkpoint_id', $checkpoint->id)->exists(), ScanFailure::AlreadyScanned);

        $bindDevice = $this->deviceToBind($run, $deviceToken);

        $distance = $this->enforceGeofence($competition->geofence_meters, $checkpoint, $position);

        if ($this->pastTimeLimit($run, $at)) {
            return ScanFailure::TimeLimitExceeded;
        }

        if ($failure = $rules->scanFailure($run, $checkpoint)) {
            throw new ScanRejected($failure);
        }

        if ($bindDevice !== null) {
            $this->bindDevice($run, $bindDevice);
        }

        $revealed = $run->locationReveals()->where('checkpoint_id', $checkpoint->id)->exists();
        $hinted = $run->hintReveals()->where('checkpoint_id', $checkpoint->id)->exists();

        $scan = $run->scans()->create([
            'checkpoint_id' => $checkpoint->id,
            'client_id' => $clientId,
            'scanned_at' => $at,
            'received_at' => $received,
            'points_awarded' => $competition->pointsFor($checkpoint, $revealed, $hinted),
            'location_revealed' => $revealed,
            'hint_revealed' => $hinted,
            'offline' => $replay && abs($at->diffInSeconds($received)) > config('race.live_scan_seconds'),
            'distance_m' => $distance,
        ]);

        // Both are sent only once the transaction commits.
        ScanRecorded::dispatch($run->competition_id, $run->user_id);

        // Completing the course finishes the run, unless it was already closed (a late upload into a closed run).
        if (! $run->isFinished() && $rules->isComplete($run)) {
            $run->close($at, RunEnd::Course);
            RunFinished::dispatch($run->competition_id, $run->user_id);
        }

        return $scan;
    }

    /**
     * A scan uploaded from an offline queue carries the phone's own clock, so it could be backdated to win on time.
     * It cannot honestly be older than what the runner needed before they could find the checkpoint: the earlier
     * checkpoints of a sequential course, or the location or hint they paid to see (the server saw those happen).
     * A time before that is moved up to it, which costs an honest phone nothing and a backdated one its advantage.
     */
    private function notBeforeItWasPossible(Run $run, Checkpoint $checkpoint, CompetitionRules $rules, Carbon $at): Carbon
    {
        $floors = array_filter([
            $rules->notBefore($run, $checkpoint),
            $run->locationReveals()->where('checkpoint_id', $checkpoint->id)->value('revealed_at'),
            $run->hintReveals()->where('checkpoint_id', $checkpoint->id)->value('revealed_at'),
        ]);

        foreach ($floors as $floor) {
            $floor = Carbon::parse($floor);
            if ($floor->greaterThan($at)) {
                $at = $floor->copy();
            }
        }

        return $at;
    }

    /**
     * Checks that the scan comes from the phone the run is bound to. Returns the token to bind the run to, or null
     * when it already is bound to this phone.
     *
     * The binding stops one account from scanning on two phones at once. It must not strand an honest kid, though: a
     * run that has no real scan yet (the kid started in one browser and scanned from another, say), or one an
     * organizer has reset, is simply bound to the phone that scans next. After the first scan it is fixed.
     *
     * @throws ScanRejected
     */
    private function deviceToBind(Run $run, ?string $deviceToken): ?string
    {
        $given = $deviceToken !== null && $deviceToken !== '';

        if ($given && $run->device_token !== null && hash_equals($run->device_token, $deviceToken)) {
            return null;
        }

        // Manual scans do not count: an organizer adding one for a runner does not mean the phone has been used.
        if ($run->device_token === null || ! $run->scans()->where('manual', false)->exists()) {
            return $given ? $deviceToken : (string) Str::uuid();
        }

        $this->guard($given, ScanFailure::DeviceMissing);

        throw new ScanRejected(ScanFailure::DeviceMismatch);
    }

    /**
     * Binds the run to a new phone. Conditional on the token being what we saw, so two phones scanning at the same
     * moment cannot both win: the loser is told it is the wrong device.
     *
     * @throws ScanRejected
     */
    private function bindDevice(Run $run, string $token): void
    {
        $query = Run::whereKey($run->getKey());
        $run->device_token === null ? $query->whereNull('device_token') : $query->where('device_token', $run->device_token);

        $this->guard($query->update(['device_token' => $token]) === 1, ScanFailure::DeviceMismatch);

        $run->setAttribute('device_token', $token)->syncOriginalAttribute('device_token');
    }

    /**
     * The time to record. A phone clock slightly ahead of ours is clamped to "now"; a scan older than the offline
     * window is refused, so a phone cannot sit on a backdated scan indefinitely.
     */
    private function scanTime(?Carbon $scannedAt, Carbon $received): Carbon
    {
        if ($scannedAt === null) {
            return $received->copy();
        }

        $at = $scannedAt->greaterThan($received) ? $received->copy() : $scannedAt->copy();

        $this->guard($received->diffInMinutes($at, true) <= config('race.max_offline_minutes'), ScanFailure::ScanTooOld);

        return $at;
    }

    /**
     * Optional anti-cheat: a scan only counts if the phone says it is near the checkpoint (so a photo of the QR code
     * sent to a friend is useless). The phone's own accuracy estimate is given as benefit of the doubt, capped, because
     * GPS under trees drifts and an honest kid should not be refused for it.
     *
     * Returns how far the phone was, in meters, or null when the competition has no geofence.
     *
     * @throws ScanRejected
     */
    private function enforceGeofence(?int $radius, Checkpoint $checkpoint, ?Position $position): ?int
    {
        if ($radius === null) {
            return null;
        }

        $this->guard($position !== null, ScanFailure::LocationRequired);

        $distance = Geo::distanceMeters($position->lat, $position->lon, $checkpoint->lat, $checkpoint->lon);
        $allowance = min(max($position->accuracy ?? 0, 0), config('race.max_gps_allowance_meters'));

        if ($distance - $allowance > $radius) {
            throw new ScanRejected(ScanFailure::TooFarFromCheckpoint, ['distance_m' => (int) round($distance), 'radius_m' => $radius]);
        }

        return (int) round($distance);
    }

    /** A queued scan made before the run was closed (finished, time limit, organizer) is still valid. */
    private function madeBeforeRunClosed(Run $run, Carbon $at, bool $replay): bool
    {
        return $replay && ! $run->isDisqualified() && $at->lessThanOrEqualTo($run->finished_at);
    }

    /** Past the time limit: the run is closed at its deadline (earlier scans keep their score). */
    private function pastTimeLimit(Run $run, Carbon $at): bool
    {
        $limit = $run->competition->time_limit_minutes;
        if ($limit === null) {
            return false;
        }

        $deadline = $run->started_at->copy()->addMinutes($limit);
        if ($at->lessThanOrEqualTo($deadline)) {
            return false;
        }

        if (! $run->isFinished()) {
            $run->close($deadline, RunEnd::TimeLimit);
            RunFinished::dispatch($run->competition_id, $run->user_id);
        }

        return true;
    }

    private function guard(bool $passes, ScanFailure $failure): void
    {
        if (! $passes) {
            throw new ScanRejected($failure);
        }
    }
}
