<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\SecurityRequest;
use App\Services\TwoFactorAuthenticator;
use Inertia\Inertia;
use Inertia\Response;

/** Where a signed-in user sets up an authenticator app and manages their passkeys. */
class SecurityController extends Controller
{
    public function show(SecurityRequest $request, TwoFactorAuthenticator $twoFactor): Response
    {
        $user = $request->user();
        $enrolling = $user->two_factor_secret !== null && ! $user->hasTwoFactorEnabled();

        return Inertia::render('profile/Security', [
            'two_factor' => [
                'enabled' => $user->hasTwoFactorEnabled(),
                'enrolling' => $enrolling,
                // Only while enrolling: afterwards the secret is never shown again.
                'qr' => $enrolling ? $twoFactor->qrCode($user, $user->two_factor_secret) : null,
                'secret' => $enrolling ? $user->two_factor_secret : null,
                'recovery_codes_left' => $user->hasTwoFactorEnabled() ? count($user->two_factor_recovery_codes ?? []) : 0,
            ],
            // Shown once, right after they are issued.
            'recovery_codes' => session('recovery_codes'),
            'passkeys' => $user->passkeys()->latest()->get()->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'created_at' => $passkey->created_at->toIso8601String(),
                'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            ])->all(),
        ]);
    }
}
