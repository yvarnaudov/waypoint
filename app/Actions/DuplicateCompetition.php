<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copies a competition's settings and course into a new draft: no runners, runs or scans.
 *
 * Checkpoints get new ids and new QR tokens, so codes printed for the old race never count in the new one.
 */
class DuplicateCompetition
{
    public function __invoke(Competition $source): Competition
    {
        return DB::transaction(function () use ($source) {
            $copy = new Competition([
                ...$source->only([
                    'organization_id', 'description', 'date', 'type', 'start_mode', 'time_limit_minutes',
                    'location_visibility', 'location_penalty_percent', 'hint_penalty_percent', 'geofence_meters',
                ]),
                'name' => __(':name (copy)', ['name' => $source->name]),
                'status' => CompetitionStatus::Inactive,
            ]);
            $copy->save();

            foreach ($source->checkpoints()->get() as $checkpoint) {
                $copy->checkpoints()->create([
                    ...$checkpoint->only(['name', 'description', 'hint', 'lat', 'lon', 'order', 'points']),
                    'qr_token' => Str::random(40),
                ]);
            }

            return $copy;
        });
    }
}
