<?php

namespace App\Http\Controllers\Administration;

use App\Actions\BuildRanking;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\RaceControlRequest;
use App\Models\Competition;
use App\Models\RunCorrection;
use App\Support\CurrentOrganization;
use Inertia\Inertia;
use Inertia\Response;

/** The organizer's live view of a race: every runner and checkpoint, with tools to fix what went wrong. */
class RaceControlController extends Controller
{
    public function show(RaceControlRequest $request, Competition $competition, BuildRanking $ranking): Response
    {
        $standings = $ranking($competition, null);

        return Inertia::render('administration/competitions/RaceControl', [
            'competition' => [
                'id' => $competition->id,
                'name' => $competition->name,
                'status' => $competition->status->value,
                'type' => $competition->type->value,
                'organization' => CurrentOrganization::namesOrganizationsFor($request->user()) ? $competition->organization->name : null,
            ],
            'ranking' => $standings['ranking'],
            'checkpoints' => $standings['checkpoints'],
            'corrections' => RunCorrection::query()
                ->whereHas('run', fn ($q) => $q->where('competition_id', $competition->id))
                ->with(['run.user:id,name', 'organizer:id,name', 'checkpoint:id,order,name'])
                ->latest('created_at')
                ->limit(30)
                ->get()
                ->map(fn (RunCorrection $c) => [
                    'id' => $c->id,
                    'action' => $c->action,
                    'runner' => $c->run->user->name,
                    'organizer' => $c->organizer?->name,
                    'checkpoint' => $c->checkpoint ? __('CP:n', ['n' => $c->checkpoint->order]).' '.$c->checkpoint->name : null,
                    'note' => $c->note,
                    'at' => $c->created_at->toIso8601String(),
                ]),
        ]);
    }
}
