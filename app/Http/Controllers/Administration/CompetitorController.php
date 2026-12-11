<?php

namespace App\Http\Controllers\Administration;

use App\Enums\CompetitionStatus;
use App\Enums\ScanFailure;
use App\Events\CompetitorsChanged;
use App\Exceptions\ScanRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\AddCompetitorRequest;
use App\Http\Requests\Administration\RemoveCompetitorRequest;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

/** Organizers register and unregister runners, also after public registration has closed. */
class CompetitorController extends Controller
{
    public function store(AddCompetitorRequest $request, Competition $competition): RedirectResponse
    {
        if ($competition->status === CompetitionStatus::Finished) {
            throw new ScanRejected(ScanFailure::RegistrationClosed);
        }

        $changes = $competition->competitors()->syncWithoutDetaching([
            $request->validated('user_id') => ['registered_at' => now()],
        ]);

        if ($changes['attached'] !== []) {
            CompetitorsChanged::dispatch($competition->id);
        }

        return back();
    }

    public function destroy(RemoveCompetitorRequest $request, Competition $competition, User $user): RedirectResponse
    {
        // A runner with a run has scans and a ranking row; they cannot simply vanish.
        if ($competition->runs()->where('user_id', $user->id)->exists()) {
            throw new ScanRejected(ScanFailure::RunnerHasStarted);
        }

        if ($competition->competitors()->detach($user->id) > 0) {
            CompetitorsChanged::dispatch($competition->id);
        }

        return back();
    }
}
