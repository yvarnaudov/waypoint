<?php

namespace App\Http\Controllers\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\GuestJoinSettingsRequest;
use App\Models\Competition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/** Turns the guest join link of a competition on or off, replaces it, and sets how many guests may join. */
class GuestJoinController extends Controller
{
    public function update(GuestJoinSettingsRequest $request, Competition $competition): RedirectResponse
    {
        match ($request->validated('action')) {
            'enable' => $competition->update(['guest_token' => $competition->guest_token ?? Str::random(48)]),
            // A new token makes the old link and any printed QR code stop working.
            'regenerate' => $competition->update(['guest_token' => Str::random(48)]),
            'disable' => $competition->update(['guest_token' => null]),
            'limit' => $competition->update(['guest_limit' => $request->validated('guest_limit')]),
        };

        return back()->with('message', __('Guest join updated.'));
    }
}
