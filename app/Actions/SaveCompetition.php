<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Enums\ScanFailure;
use App\Exceptions\ScanRejected;
use App\Models\Competition;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates or updates a competition together with its checkpoints.
 *
 * Checkpoints are matched by id and updated in place, never deleted and recreated: their ids are printed in
 * QR codes and referenced by scans. Once a race has started its rules and course are frozen.
 */
class SaveCompetition
{
    /** Settings that change how a race is run; frozen once it has started. */
    private const FROZEN_SETTINGS = ['type', 'start_mode', 'time_limit_minutes', 'location_visibility', 'location_penalty_percent', 'hint_penalty_percent', 'geofence_meters'];

    /**
     * @param  array<string, mixed>  $data validated input; `checkpoints` (ordered) is optional
     *
     * @throws ScanRejected
     */
    public function __invoke(Competition $competition, array $data): Competition
    {
        $checkpoints = $data['checkpoints'] ?? null;
        $settings = Arr::except($data, ['checkpoints']);
        $locked = $competition->exists && in_array($competition->status, [CompetitionStatus::Started, CompetitionStatus::Finished], true);

        if ($locked) {
            $this->guardFrozenSettings($competition, $settings);
        }

        // Inputs carry a UTC offset (browsers send ISO strings); store them in the app timezone, not offset-stripped.
        foreach (['date', 'registration_closes_at'] as $field) {
            if (! empty($settings[$field])) {
                $settings[$field] = Carbon::parse($settings[$field])->setTimezone(config('app.timezone'));
            }
        }

        return DB::transaction(function () use ($competition, $settings, $checkpoints, $locked) {
            $competition->fill($settings)->save();

            if ($checkpoints !== null) {
                $this->syncCheckpoints($competition, $checkpoints, $locked);
            }

            // Checkpoint names and order are part of the ranking (no race event announces an edit).
            DB::afterCommit(fn () => BuildRanking::forget($competition->id));

            return $competition;
        });
    }

    /** @param array<string, mixed> $settings */
    private function guardFrozenSettings(Competition $competition, array $settings): void
    {
        foreach (self::FROZEN_SETTINGS as $key) {
            if (! array_key_exists($key, $settings)) {
                continue;
            }

            $current = $competition->{$key};
            $current = $current instanceof \BackedEnum ? $current->value : $current;

            if ($current !== $settings[$key]) {
                throw new ScanRejected(ScanFailure::CompetitionLocked);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  \Illuminate\Support\Collection<string, \App\Models\Checkpoint>  $existing
     */
    private function pointsUnchanged(array $rows, $existing): bool
    {
        return collect($rows)->every(fn ($row) => ! isset($row['points']) || (int) $row['points'] === $existing[$row['id']]->points);
    }

    /** @param list<array<string, mixed>> $rows */
    private function syncCheckpoints(Competition $competition, array $rows, bool $locked): void
    {
        $existing = $competition->checkpoints()->get()->keyBy('id');
        $incomingIds = collect($rows)->pluck('id')->filter()->values();

        if ($locked) {
            // Same checkpoints, same order. Only then is it safe to look rows up by id.
            $sameCourse = $incomingIds->count() === count($rows) && $incomingIds->all() === $existing->keys()->all();

            if (! $sameCourse || ! $this->pointsUnchanged($rows, $existing)) {
                throw new ScanRejected(ScanFailure::CompetitionLocked);
            }
        }

        $competition->checkpoints()->whereKey($existing->keys()->diff($incomingIds)->all())->delete();

        foreach ($rows as $index => $row) {
            $attributes = [
                'name' => $row['name'],
                'description' => $row['description'] ?? null,
                'hint' => $row['hint'] ?? null,
                'lat' => $row['lat'],
                'lon' => $row['lon'],
                'order' => $index + 1,
            ];

            if (isset($row['points'])) {
                $attributes['points'] = $row['points'];
            }

            if (! empty($row['id'])) {
                $existing[$row['id']]->update($attributes);
            } else {
                $competition->checkpoints()->create([...$attributes, 'qr_token' => Str::random(40)]);
            }
        }
    }
}
