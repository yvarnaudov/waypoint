<?php

namespace App\Http\Controllers\Auth;

use App\Actions\JoinAsGuest;
use App\Actions\RegisterForCompetition;
use App\Enums\CompetitionStatus;
use App\Exceptions\ScanRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GuestJoinRequest;
use App\Models\Competition;
use App\Models\User;
use App\Services\GuestNames;
use App\Support\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Join a race from the link or QR code an organizer shows at the event. Opening the URL only shows a page; creating
 * the guest account needs the POST. There is no public "guest" button, so finding the site gives nobody accounts.
 */
class GuestJoinController extends Controller
{
    public function show(GuestJoinRequest $request, string $token, GuestNames $names): Response
    {
        $competition = $this->competition($token);

        $open = $competition->status === CompetitionStatus::Active;
        $full = User::where('guest_of_competition_id', $competition->id)->count() >= $competition->guest_limit;

        return Inertia::render('auth/Join', [
            'token' => $token,
            'competition' => [
                'name' => $competition->name,
                // Joining makes you a member of this organization, so a multi-tenant site names it.
                'organization' => CurrentOrganization::isMultiTenant() ? $competition->organization->name : null,
                'contact' => CurrentOrganization::isMultiTenant() ? $competition->organization->contact() : null,
            ],
            // 'open' | 'closed' | 'full'
            'state' => ! $open ? 'closed' : ($full && $request->user() === null ? 'full' : 'open'),
            'suggestion' => $names->random(),
            'me' => $request->user()?->name,
        ]);
    }

    public function store(GuestJoinRequest $request, string $token, JoinAsGuest $join, RegisterForCompetition $register): RedirectResponse
    {
        $competition = $this->competition($token);

        try {
            if ($request->user()) {
                $register($request->user(), $competition);
            } else {
                $user = $join($competition, $request->validated('name'));

                Auth::login($user, remember: true);
                $request->session()->regenerate();
            }
        } catch (ScanRejected $e) {
            throw ValidationException::withMessages(['race' => $e->getMessage()]);
        }

        return redirect()->route('competitions.show', $competition);
    }

    private function competition(string $token): Competition
    {
        return Competition::where('guest_token', $token)->firstOrFail();
    }
}
