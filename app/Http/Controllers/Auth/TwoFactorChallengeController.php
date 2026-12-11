<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Services\TwoFactorAuthenticator;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** The second step of signing in for accounts with an authenticator app: a 6-digit code, or a recovery code. */
class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if (PendingTwoFactorLogin::user($request) === null) {
            return redirect()->route('login');
        }

        return Inertia::render('auth/TwoFactorChallenge');
    }

    public function store(TwoFactorChallengeRequest $request, TwoFactorAuthenticator $twoFactor): RedirectResponse
    {
        $user = PendingTwoFactorLogin::user($request);

        if ($user === null) {
            return redirect()->route('login');
        }

        $request->ensureIsNotRateLimited($user);

        $valid = $request->filled('code')
            ? $twoFactor->verify($user, $request->string('code'))
            : $twoFactor->consumeRecoveryCode($user, $request->string('recovery_code'));

        if (! $valid) {
            $request->recordFailure($user);

            return back()->withErrors([
                $request->filled('code') ? 'code' : 'recovery_code' => $request->filled('code')
                    ? __('That code is not valid.')
                    : __('That recovery code is not valid.'),
            ]);
        }

        $request->clearFailures($user);
        $remember = PendingTwoFactorLogin::remember($request);
        PendingTwoFactorLogin::forget($request);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route('home'));
    }
}
