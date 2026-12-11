<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmTwoFactorRequest;
use App\Http\Requests\SecurityRequest;
use App\Services\TwoFactorAuthenticator;
use Illuminate\Http\RedirectResponse;

class TwoFactorController extends Controller
{
    /** Starts enrolling: a fresh secret, not active until a code from the app proves it works. */
    public function store(SecurityRequest $request, TwoFactorAuthenticator $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            $user->forceFill(['two_factor_secret' => $twoFactor->generateSecret()])->save();
        }

        return redirect()->route('security');
    }

    public function confirm(ConfirmTwoFactorRequest $request, TwoFactorAuthenticator $twoFactor): RedirectResponse
    {
        $user = $request->user();

        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled()) {
            return redirect()->route('security');
        }

        if (! $twoFactor->verify($user, $request->string('code'))) {
            return back()->withErrors(['code' => __('That code is not valid.')]);
        }

        $codes = $twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('security')
            ->with('recovery_codes', $codes)
            ->with('message', __('Two-factor authentication is on.'));
    }

    public function regenerateRecoveryCodes(SecurityRequest $request, TwoFactorAuthenticator $twoFactor): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->hasTwoFactorEnabled(), 404);

        $codes = $twoFactor->generateRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('security')->with('recovery_codes', $codes);
    }

    /** Turns it off, or abandons an enrollment that was never confirmed. */
    public function destroy(SecurityRequest $request): RedirectResponse
    {
        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('security')->with('message', __('Two-factor authentication is off.'));
    }
}
