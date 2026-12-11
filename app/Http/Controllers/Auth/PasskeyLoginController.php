<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPasskeys\Actions\FindPasskeyToAuthenticateAction;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyAuthenticationOptionsAction;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

/**
 * Signing in with a passkey. A passkey already is two factors (the device, and the fingerprint or PIN that unlocks it),
 * so it does not ask for an authenticator code on top. Both endpoints answer JSON: the page drives the browser's
 * WebAuthn dialog in between.
 */
class PasskeyLoginController extends Controller
{
    public function options(): JsonResponse
    {
        $action = Config::getAction('generate_passkey_authentication_options', GeneratePasskeyAuthenticationOptionsAction::class);

        return response()->json(json_decode($action->execute(), true));
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'credential' => ['required', 'array'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        // One challenge, one try: pulled so a captured response can not be replayed against the same options.
        $options = Session::pull('passkey-authentication-options');

        $passkey = null;

        if (filled($options)) {
            $find = Config::getAction('find_passkey', FindPasskeyToAuthenticateAction::class);

            try {
                $passkey = $find->execute(json_encode($request->input('credential')), $options);
            } catch (Throwable $e) {
                Log::warning('Passkey sign-in failed: '.$e->getMessage());
                $passkey = null;
            }
        }

        // Soft-deleted users have no `authenticatable`, so they can not sign in this way either.
        $user = $passkey?->authenticatable;

        if ($user === null) {
            throw ValidationException::withMessages([
                'credential' => __('That passkey did not work. Try again, or sign in with your password.'),
            ]);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());

        return response()->json(['redirect' => redirect()->intended(route('home'))->getTargetUrl()]);
    }
}
