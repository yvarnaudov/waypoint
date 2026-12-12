<?php

namespace App\Actions;

use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\Run;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;

/** A person's own page: who they are, what they are signed up for, and how every race they ran went. */
class BuildProfile
{
    private const HISTORY_LIMIT = 30;

    /** @return array<string, mixed> */
    public function __invoke(User $user, BuildRanking $ranking): array
    {
        $runs = Run::query()
            ->where('user_id', $user->id)
            ->whereHas('competition', fn (Builder $q) => $q->visibleTo($user)->where('status', '!=', CompetitionStatus::Inactive))
            ->with(['competition' => fn ($q) => $q->withCount('checkpoints'), 'scans'])
            ->get()
            ->sortByDesc(fn (Run $run) => $run->competition->date)
            ->take(self::HISTORY_LIMIT)
            ->values();

        $history = $runs->map(fn (Run $run) => $this->entry($run, $user, $ranking));

        $upcoming = Competition::query()
            ->visibleTo($user)
            ->whereIn('status', [CompetitionStatus::Active, CompetitionStatus::Started])
            ->whereHas('competitors', fn (Builder $q) => $q->whereKey($user->id))
            ->whereDoesntHave('runs', fn (Builder $q) => $q->where('user_id', $user->id))
            ->withCount('checkpoints')
            ->orderBy('date')
            ->get()
            ->map(fn (Competition $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'date' => $c->date->toIso8601String(),
                'status' => $c->status->value,
                'checkpoints' => $c->checkpoints_count,
            ]);

        $ranked = $history->filter(fn ($h) => $h['rank'] !== null);

        return [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role?->value,
            ],
            'organizations' => CurrentOrganization::isMultiTenant()
                ? $user->organizations->sortBy('name')->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'role' => $o->pivot->role->value])->values()
                : null,
            'stats' => [
                'races' => $history->count(),
                'completed' => $history->where('completed', true)->count(),
                'podiums' => $ranked->where('rank', '<=', 3)->where('finished_race', true)->count(),
                'best_rank' => $ranked->where('finished_race', true)->min('rank'),
            ],
            'upcoming' => $upcoming->values(),
            'history' => $history,
        ];
    }

    /** @return array<string, mixed> */
    private function entry(Run $run, User $user, BuildRanking $ranking): array
    {
        $competition = $run->competition;
        $total = $competition->checkpoints_count;
        $last = $run->scans->max('scanned_at');
        $row = collect($ranking($competition, $user)['ranking'])->firstWhere('user_id', $user->id);

        return [
            'competition' => [
                'id' => $competition->id,
                'name' => $competition->name,
                'date' => $competition->date->toIso8601String(),
                'status' => $competition->status->value,
            ],
            'checkpoints_done' => $run->scans->count(),
            'checkpoints_total' => $total,
            'completed' => $total > 0 && $run->scans->count() >= $total,
            'score' => (int) $run->scans->sum('points_awarded'),
            'time' => $last ? (int) abs($run->started_at->diffInSeconds($last)) : 0,
            // Null for disqualified runners. While a race is still live the position can still change.
            'rank' => $row['rank'] ?? null,
            'dnf' => $run->isDisqualified(),
            'finished_race' => $competition->status === CompetitionStatus::Finished,
            'live' => $competition->status === CompetitionStatus::Started && ! $run->isFinished(),
        ];
    }
}
