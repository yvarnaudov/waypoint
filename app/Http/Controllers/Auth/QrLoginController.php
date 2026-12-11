<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\QrLoginRequest;
use App\Models\LoginToken;
use App\Support\PendingTwoFactorLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Passwordless login for kids: an organizer shows or prints a QR code, the kid scans it,
 * confirms who they are, and is signed in. Opening the URL alone never logs anyone in.
 */
class QrLoginController extends Controller
{
    /**
     * Only failed lookups are limited, not logins. Kids at an event sit behind one venue Wi-Fi (one IP) and sign in at
     * the same moment, so counting every request would lock the whole room out. A valid token is 48 random characters:
     * guessing one means many failures, and failures are what this caps.
     */
    private const MAX_FAILURES_PER_MINUTE = 10;

    public function show(QrLoginRequest $request, string $token): Response
    {
        $this->refuseGuessers($request);

        $login = LoginToken::findUsable($token);

        if ($login === null) {
            $this->recordFailure($request);
        }

        // Only the display name is exposed, and only for a usable token.
        return Inertia::render('auth/QrLogin', [
            'token' => $token,
            'name' => $login?->user->name,
        ]);
    }

    public function store(QrLoginRequest $request, string $token): RedirectResponse
    {
        $this->refuseGuessers($request);

        $login = LoginToken::findUsable($token);

        if ($login === null || ! $login->consume()) {
            $this->recordFailure($request);

            throw ValidationException::withMessages([
                'token' => __('This QR code is invalid, expired, or has already been used.'),
            ]);
        }

        // A QR card replaces the password, not the authenticator code.
        if ($login->user->hasTwoFactorEnabled()) {
            PendingTwoFactorLogin::start($request, $login->user, remember: true);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($login->user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('home');
    }

    private function failureKey(QrLoginRequest $request): string
    {
        return 'qr-login-failures:'.$request->ip();
    }

    private function refuseGuessers(QrLoginRequest $request): void
    {
        $key = $this->failureKey($request);

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILURES_PER_MINUTE)) {
            abort(429, headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }
    }

    private function recordFailure(QrLoginRequest $request): void
    {
        RateLimiter::hit($this->failureKey($request), 60);
    }
}
