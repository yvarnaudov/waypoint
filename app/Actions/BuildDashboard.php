<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Home dashboard: headline numbers, what is on now, what is coming up, and recent results. */
class BuildDashboard
{
    /** @return array<string, mixed> */
    public function __invoke(User $user, BuildRanking $ranking): array
    {
        $visible = fn () => Competition::query()->visibleTo($user)->where('status', '!=', CompetitionStatus::Inactive);

        // Two lists, not one: what is running now, and what is still open for registration (soonest first).
        $section = fn (CompetitionStatus $status) => $visible()
            ->where('status', $status)
            ->with('organization')
            ->withCount(['checkpoints', 'competitors'])
            ->withExists(['competitors as registered' => fn (Builder $q) => $q->whereKey($user->getKey())])
            ->orderBy('date')
            ->limit(6)
            ->get();

        $past = $visible()
            ->where('status', CompetitionStatus::Finished)
            ->withCount('checkpoints')
            ->orderByDesc('date')
            ->limit(5)
            ->get()
            ->map(fn (Competition $c) => $this->pastEntry($c, $ranking));

        return [
            'stats' => [
                'competitions' => $visible()->count(),
                'active_runners' => Run::whereNull('finished_at')
                    ->whereHas('competition', fn (Builder $q) => $q->visibleTo($user)->where('status', CompetitionStatus::Started))
                    ->count(),
                'finished_today' => $visible()->where('status', CompetitionStatus::Finished)->whereDate('date', today())->count(),
                'races_today' => $visible()->whereDate('date', today())->count(),
                'avg_finish_seconds' => $this->averageFinishSeconds($user),
            ],
            'active' => CompetitionResource::collection($section(CompetitionStatus::Started))->resolve(),
            'upcoming' => CompetitionResource::collection($section(CompetitionStatus::Active))->resolve(),
            'past' => $past->values(),
        ];
    }

    /** Average time from start to last scan over runs that completed their course; null when there are none. */
    private function averageFinishSeconds(User $user): ?int
    {
        $times = Run::query()
            ->whereHas('competition', fn (Builder $q) => $q->visibleTo($user))
            ->whereNotNull('finished_at')
            ->whereHas('scans')
            ->withMax('scans', 'scanned_at')
            ->withCount('scans')
            ->with(['competition' => fn ($q) => $q->select('id')->withCount('checkpoints')])
            ->latest('finished_at')
            ->limit(500)
            ->get()
            ->filter(fn (Run $run) => $run->scans_count >= $run->competition->checkpoints_count)
            ->map(fn (Run $run) => abs($run->started_at->diffInSeconds($run->scans_max_scanned_at)));

        return $times->isEmpty() ? null : (int) round($times->avg());
    }

    /** @return array<string, mixed> */
    private function pastEntry(Competition $competition, BuildRanking $ranking): array
    {
        $rows = collect($ranking($competition, null)['ranking']);
        $finishers = $rows->where('checkpoints', '>=', $competition->checkpoints_count)->where('checkpoints', '>', 0)->count();
        $winner = $rows->first(fn ($row) => $row['checkpoints'] > 0);

        return [
            'id' => $competition->id,
            'name' => $competition->name,
            'date' => $competition->date->toIso8601String(),
            'finishers' => $finishers,
            'winner' => $winner['name'] ?? null,
        ];
    }
}
