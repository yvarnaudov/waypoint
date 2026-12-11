<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Landing page of the emailed welcome link (signed, valid 24h) where a new user picks a password. */
class WelcomeController extends Controller
{
    public function show(Request $request, User $user): Response
    {
        abort_if($user->password_set_at !== null, 403);

        return Inertia::render('auth/Welcome', [
            'name' => $user->name,
            // The signed URL must be posted to unchanged; it authorizes the request.
            'submitUrl' => $request->fullUrl(),
        ]);
    }

    public function store(SetPasswordRequest $request, User $user): RedirectResponse
    {
        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'password_set_at' => now(),
        ])->save();

        // The link was delivered by email, which proves ownership of the address.
        if ($user->email !== null && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
