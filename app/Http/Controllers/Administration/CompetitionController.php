<?php

namespace App\Http\Controllers\Administration;

use App\Actions\ChangeCompetitionStatus;
use App\Actions\DeleteCompetition;
use App\Actions\DuplicateCompetition;
use App\Actions\SaveCompetition;
use App\Enums\CompetitionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\CopyCompetitionRequest;
use App\Http\Requests\Administration\CreateCompetitionRequest;
use App\Http\Requests\Administration\DeleteCompetitionRequest;
use App\Http\Requests\Administration\EditCompetitionRequest;
use App\Http\Requests\Administration\IndexCompetitionsRequest;
use App\Http\Requests\Administration\SaveCompetitionRequest;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Models\User;
use App\Services\QrCodeRenderer;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CompetitionController extends Controller
{
    public function index(IndexCompetitionsRequest $request, CurrentOrganization $organization): Response
    {
        $searched = fn () => Competition::query()
            ->ownedBy($organization->get())
            ->when($request->validated('search'), fn (Builder $q, string $term) => $q->where(
                fn (Builder $q) => $q->where('name', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%")
            ));

        // How many of the searched competitions each status filter would show, so the filter can say so.
        $counts = $searched()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')
            ->map(fn ($n) => (int) $n);

        $competitions = $searched()
            ->when($request->validated('status'), fn (Builder $q, string $status) => $q->where('status', $status))
            ->with('organization')
            ->withCount(['checkpoints', 'competitors'])
            ->orderByDesc('date')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('administration/competitions/Index', [
            'search' => $request->validated('search', ''),
            'status' => $request->validated('status'),
            'counts' => (object) $counts->all(),
            'competitions' => CompetitionResource::collection($competitions),
        ]);
    }

    public function create(CreateCompetitionRequest $request): Response
    {
        return Inertia::render('administration/competitions/Edit', [
            'competition' => null,
            'checkpoints' => [],
            'competitors' => [],
        ]);
    }

    public function store(SaveCompetitionRequest $request, SaveCompetition $save): RedirectResponse
    {
        $competition = new Competition(['status' => CompetitionStatus::Inactive]);

        $save($competition, $request->validated());

        return redirect()
            ->route('administration.competitions.edit', $competition)
            ->with('message', __('Competition saved. Add checkpoints and runners, then open it for registration.'));
    }

    public function edit(EditCompetitionRequest $request, Competition $competition, QrCodeRenderer $qr): Response
    {
        $competition->loadCount(['checkpoints', 'competitors']);
        $started = $competition->runs()->pluck('user_id')->flip();

        return Inertia::render('administration/competitions/Edit', [
            'competition' => (new CompetitionResource($competition))->resolve(),
            'statusTransitions' => ChangeCompetitionStatus::transitionsFor($competition),
            'checkpoints' => $competition->checkpoints()->get()->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'description' => $c->description,
                'hint' => $c->hint,
                'lat' => $c->lat,
                'lon' => $c->lon,
                'points' => $c->points,
            ])->values(),
            'guest_join' => [
                'enabled' => $competition->guest_token !== null,
                'limit' => $competition->guest_limit,
                'count' => User::where('guest_of_competition_id', $competition->id)->count(),
                // Always the default locale, like the checkpoint QR codes, so a printed code keeps working.
                'url' => $link = $competition->guest_token ? route('guest-join.show', ['locale' => config('app.locale'), 'token' => $competition->guest_token]) : null,
                'qr' => $link ? $qr->dataUri($link) : null,
            ],
            'competitors' => $competition->competitors()->orderBy('name')->get()->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'has_run' => $started->has($u->id),
            ])->values(),
        ]);
    }

    public function update(SaveCompetitionRequest $request, Competition $competition, SaveCompetition $save): RedirectResponse
    {
        $save($competition, $request->validated());

        return back()->with('message', __('Competition saved.'));
    }

    public function copy(CopyCompetitionRequest $request, Competition $competition, DuplicateCompetition $duplicate): RedirectResponse
    {
        $copy = $duplicate($competition);

        return redirect()
            ->route('administration.competitions.edit', $copy)
            ->with('message', __('Competition copied. Set the date, add runners, then open it for registration.'));
    }

    public function destroy(DeleteCompetitionRequest $request, Competition $competition, DeleteCompetition $delete): RedirectResponse
    {
        $delete($competition);

        return redirect()->route('administration.competitions.index')->with('message', __('Competition deleted.'));
    }
}
