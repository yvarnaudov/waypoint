<?php

namespace App\Actions;

use App\Models\Competition;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Leaderboard: higher score, then more checkpoints, then lower time (start to last scan). Disqualified runners come last, unranked.
 * Exposes names only, never contact details.
 */
class BuildRanking
{
    /** A safety net only: every change to a race replaces the cached copy at once (see `forget`). */
    private const CACHE_SECONDS = 30;

    /**
     * Every scan makes every open leaderboard, race-control board and runner page on that race ask for the ranking
     * again, so it is built once per change and shared. The viewer-specific part (`is_me`) is added afterwards.
     *
     * @return array<string, mixed>
     */
    public function __invoke(Competition $competition, ?User $viewer): array
    {
        $cached = Cache::remember(self::key($competition->id), self::CACHE_SECONDS, fn () => $this->build($competition));

        return [
            'ranking' => collect($cached['ranking'])->map(fn (array $row) => [
                ...$row,
                'is_me' => $viewer !== null && $row['user_id'] === $viewer->id,
            ])->values(),
            'checkpoints' => $cached['checkpoints'],
        ];
    }

    /**
     * Drops the cached ranking of a competition. Called on every race event, after its transaction commits.
     *
     * The key carries a version that changes here, instead of deleting one fixed key: a request that read the old
     * data just before the change and stores its result just after would otherwise put a stale ranking back.
     */
    public static function forget(string $competitionId): void
    {
        Cache::forever("ranking-version:{$competitionId}", Str::random(12));
    }

    private static function key(string $competitionId): string
    {
        $version = Cache::rememberForever("ranking-version:{$competitionId}", fn () => Str::random(12));

        return "ranking:{$competitionId}:{$version}";
    }

    /** @return array{ranking: array<int, array<string, mixed>>, checkpoints: array<int, array<string, mixed>>} */
    private function build(Competition $competition): array
    {
        $checkpoints = $competition->checkpoints()->get(['id', 'name', 'order']);

        $rows = $competition->runs()->with(['user:id,name', 'scans'])->get()->map(function ($run) {
            $last = $run->scans->max('scanned_at');

            return [
                'run_id' => $run->id,
                'user_id' => $run->user_id,
                'name' => $run->user->name,
                'score' => (int) $run->scans->sum('points_awarded'),
                'checkpoints' => $run->scans->count(),
                'time' => $last ? (int) abs($run->started_at->diffInSeconds($last)) : 0,
                'started_at' => $run->started_at->toIso8601String(),
                'finished' => $run->isFinished(),
                'finish_reason' => $run->finish_reason?->value,
                // Disqualified (DNF) runners are listed after everyone else and carry no rank.
                'dnf' => $run->isDisqualified(),
                'dnf_reason' => $run->disqualified_reason,
                'scans' => $run->scans->sortBy('scanned_at')->map(fn ($s) => [
                    'id' => $s->id,
                    'manual' => $s->manual,
                    'offline' => $s->offline,
                    'distance_m' => $s->distance_m,
                    'checkpoint_id' => $s->checkpoint_id,
                    'scanned_at' => $s->scanned_at->toIso8601String(),
                    'points_awarded' => $s->points_awarded,
                ])->values()->all(),
            ];
        });

        $ordered = $rows
            ->sort(fn ($a, $b) => [$a['dnf'], $b['score'], $b['checkpoints'], $a['time'], $a['name']]
                <=> [$b['dnf'], $a['score'], $a['checkpoints'], $b['time'], $b['name']])
            ->values();

        $position = 0;
        // By-reference closure on purpose: an arrow function would capture $position by value and rank everyone 1.
        $ranking = $ordered->map(function ($row) use (&$position) {
            return ['rank' => $row['dnf'] ? null : ++$position, ...$row];
        });

        // Plain arrays: they are what goes into the cache.
        return ['ranking' => $ranking->all(), 'checkpoints' => $checkpoints->toArray()];
    }
}
