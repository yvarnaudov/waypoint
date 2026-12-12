<?php

namespace App\Http\Controllers\Competitions;

use App\Actions\ChangeCompetitionStatus;
use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Competitions\IndexCompetitionsRequest;
use App\Http\Requests\Competitions\ShowCompetitionRequest;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Models\Run;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class CompetitionController extends Controller
{
    public function index(IndexCompetitionsRequest $request): Response
    {
        $tab = $request->validated('tab', 'live');

        $status = match ($tab) {
            'live' => CompetitionStatus::Started,
            'open' => CompetitionStatus::Active,
            'past' => CompetitionStatus::Finished,
        };

        $userId = $request->user()->getKey();

        $competitions = Competition::query()
            ->visibleTo($request->user())
            ->where('status', $status)
            ->when($request->validated('search'), fn (Builder $q, string $term) => $q->where(
                fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%")
            ))
            ->with('organization')
            ->withCount(['checkpoints', 'competitors'])
            ->withExists(['competitors as registered' => fn (Builder $q) => $q->whereKey($userId)])
            ->orderBy('date', $tab === 'past' ? 'desc' : 'asc')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('competitions/Index', [
            'tab' => $tab,
            'search' => $request->validated('search', ''),
            'competitions' => CompetitionResource::collection($competitions),
        ]);
    }

    public function show(ShowCompetitionRequest $request, Competition $competition): Response
    {
        $userId = $request->user()->getKey();

        $competition->loadCount(['checkpoints', 'competitors']);

        $run = Run::where('competition_id', $competition->id)->where('user_id', $userId)->first();

        return Inertia::render('competitions/Show', [
            'competition' => (new CompetitionResource($competition))->resolve(),
            'registered' => $competition->competitors()->whereKey($userId)->exists(),
            // Everyone registered, so runners can see who else is coming. Names only: never contact details.
            'competitors' => $competition->competitors()->orderBy('name')->get(['users.id', 'users.name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'run' => $run ? ['started_at' => $run->started_at->toIso8601String(), 'finished_at' => $run->finished_at?->toIso8601String()] : null,
            // Multi-tenant sites: how to reach the organization running the race, if it said.
            'contact' => CurrentOrganization::isMultiTenant() ? $competition->organization->contact() : null,
            'canManage' => $canManage = $request->user()->can('manage', $competition),
            'statusTransitions' => $canManage ? ChangeCompetitionStatus::transitionsFor($competition) : [],
        ]);
    }
}
