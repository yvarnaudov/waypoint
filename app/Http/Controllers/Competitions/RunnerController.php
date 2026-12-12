<?php

namespace App\Http\Controllers\Competitions;

use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\ShowRunnerRequest;
use App\Http\Requests\Scans\ScanLandingRequest;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Models\Run;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

/** The phone screen a kid keeps open during a race. */
class RunnerController extends Controller
{
    public function show(ShowRunnerRequest $request): Response
    {
        $userId = $request->user()->getKey();

        // Every live race this user is registered for, earliest first.
        $live = Competition::query()
            ->visibleTo($request->user())
            ->where('status', CompetitionStatus::Started)
            ->whereHas('competitors', fn (Builder $q) => $q->whereKey($userId))
            ->withCount('checkpoints')
            ->orderBy('started_at')
            ->get();

        // `?competition=` picks one of them; anything else falls back to the earliest.
        $competition = $live->firstWhere('id', $request->validated('competition')) ?? $live->first();

        $run = $competition
            ? Run::where('competition_id', $competition->id)->where('user_id', $userId)->first()
            : null;

        return Inertia::render('run/Index', [
            'competition' => $competition ? (new CompetitionResource($competition))->resolve() : null,
            'live' => $live->map(fn (Competition $c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'run' => $run ? [
                'started_at' => $run->started_at->toIso8601String(),
                'finished_at' => $run->finished_at?->toIso8601String(),
            ] : null,
        ]);
    }

    /** Opened by scanning a checkpoint QR with the phone's own camera; confirms before registering. */
    public function scan(ScanLandingRequest $request, string $token): Response
    {
        return Inertia::render('scan/Confirm', ['token' => $token]);
    }
}
