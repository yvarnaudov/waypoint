<?php

namespace App\Actions;

use App\Enums\LocationVisibility;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;

/**
 * The runner's own view of a race. Clues and locations the runner has not earned are removed
 * here, on the server, so they never reach the client.
 */
class BuildProgress
{
    /** @return array<string, mixed> */
    public function __invoke(User $user, Competition $competition): array
    {
        $run = Run::where('competition_id', $competition->id)->where('user_id', $user->id)->first();

        if ($run === null) {
            return ['run' => null, 'checkpoints' => [], 'score' => 0, 'time' => 0, 'server_time' => now()->toIso8601String()];
        }

        $rules = $competition->type->rules();
        $scans = $run->scans()->get()->keyBy('checkpoint_id');
        $all = $competition->checkpoints()->get();
        // So the rules can judge every checkpoint without a query each.
        $run->setRelation('scans', $scans->values());
        $run->setRelation('competition', $competition->setRelation('checkpoints', $all));
        $revealed = $run->locationReveals()->pluck('checkpoint_id')->flip();
        $hinted = $run->hintReveals()->pluck('checkpoint_id')->flip();
        $onRequest = $competition->location_visibility === LocationVisibility::OnRequest;
        $never = $competition->location_visibility === LocationVisibility::Never;

        $checkpoints = $all->map(function ($checkpoint) use ($competition, $rules, $run, $scans, $revealed, $hinted, $onRequest, $never) {
            $scan = $scans->get($checkpoint->id);
            $unlocked = $scan !== null || $rules->revealsClue($run, $checkpoint);
            // Never: not even after the scan, so a finished runner cannot pass the coordinates on to the others.
            $showLocation = ! $never && $unlocked && (! $onRequest || $scan !== null || $revealed->has($checkpoint->id));

            return [
                'id' => $checkpoint->id,
                'order' => $checkpoint->order,
                'points' => $checkpoint->points,
                'name' => $unlocked ? $checkpoint->name : null,
                'clue' => $unlocked ? $checkpoint->description : null,
                // The hint text only leaves the server once the runner has paid for it (or has already scanned the point).
                'hint' => $unlocked && $checkpoint->hint !== null && ($scan !== null || $hinted->has($checkpoint->id)) ? $checkpoint->hint : null,
                'hint_available' => $unlocked && $scan === null && $checkpoint->hint !== null && ! $hinted->has($checkpoint->id),
                // What showing the hint or the location would cost on this checkpoint, in its own points.
                'hint_penalty' => $competition->hintPenaltyFor($checkpoint),
                'location_penalty' => $onRequest ? $competition->locationPenaltyFor($checkpoint) : 0,
                'lat' => $showLocation ? $checkpoint->lat : null,
                'lon' => $showLocation ? $checkpoint->lon : null,
                'unlocked' => $unlocked,
                // Hidden and for sale: only where the runner can pay to see it.
                'location_hidden' => $onRequest && $unlocked && ! $showLocation,
                'scanned_at' => $scan?->scanned_at?->toIso8601String(),
                'points_awarded' => $scan?->points_awarded,
            ];
        })->values();

        $last = $scans->max('scanned_at');

        return [
            'run' => [
                'started_at' => $run->started_at->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
            ],
            'checkpoints' => $checkpoints,
            'score' => (int) $scans->sum('points_awarded'),
            'time' => $last ? (int) abs($run->started_at->diffInSeconds($last)) : 0,
            'time_limit_minutes' => $competition->time_limit_minutes,
            // Lets the phone correct for a wrong local clock when it runs the live timer.
            'server_time' => now()->toIso8601String(),
        ];
    }
}
