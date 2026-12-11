<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Someone who has proven the first factor (password or QR card) but not yet the authenticator code. They are not
 * signed in: the session only remembers who they are, for a few minutes, so the challenge page knows whom to check.
 */
class PendingTwoFactorLogin
{
    private const LIFETIME_SECONDS = 600;

    public static function start(Request $request, User $user, bool $remember): void
    {
        $request->session()->put('two_factor.login', [
            'id' => $user->getKey(),
            'remember' => $remember,
            'at' => now()->timestamp,
        ]);
    }

    public static function user(Request $request): ?User
    {
        $pending = $request->session()->get('two_factor.login');

        if (! is_array($pending) || now()->timestamp - $pending['at'] > self::LIFETIME_SECONDS) {
            self::forget($request);

            return null;
        }

        return User::find($pending['id']);
    }

    public static function remember(Request $request): bool
    {
        return (bool) $request->session()->get('two_factor.login.remember', false);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget('two_factor.login');
    }
}
