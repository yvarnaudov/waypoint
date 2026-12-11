<?php

namespace App\Http\Controllers;

use App\Actions\BuildProfile;
use App\Actions\BuildRanking;
use App\Http\Requests\ShowProfileRequest;
use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(ShowProfileRequest $request, BuildProfile $profile, BuildRanking $ranking): Response
    {
        return Inertia::render('profile/Show', $profile($request->user(), $ranking));
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $emailChanged = $request->changesEmail();

        $user->fill($request->safe()->only(['name', 'email', 'phone']));

        // The new address has to prove it is reachable before the account trusts it.
        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged && $user->email !== null) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('profile')->with('message', __('Profile saved.'));
    }
}
