<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasskeyRequest;
use App\Http\Requests\SecurityRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPasskeys\Actions\GeneratePasskeyRegisterOptionsAction;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Spatie\LaravelPasskeys\Support\Config;
use Throwable;

class PasskeyController extends Controller
{
    /** The challenge the browser must sign to create a passkey; kept in the session for the check in store(). */
    public function options(SecurityRequest $request): JsonResponse
    {
        $this->ensureRoomForAnother($request);

        $action = Config::getAction('generate_passkey_register_options', GeneratePasskeyRegisterOptionsAction::class);
        $options = $action->execute($request->user());

        Session::put('passkey-registration-options', $options);

        return response()->json(json_decode($options, true));
    }

    public function store(PasskeyRequest $request): JsonResponse
    {
        $this->ensureRoomForAnother($request);

        $options = Session::pull('passkey-registration-options');

        if (blank($options)) {
            throw ValidationException::withMessages(['credential' => __('That passkey could not be added. Try again.')]);
        }

        $store = Config::getAction('store_passkey', StorePasskeyAction::class);

        try {
            $store->execute(
                $request->user(),
                json_encode($request->input('credential')),
                $options,
                $request->getHost(),
                ['name' => $request->input('name') ?: __('Passkey')],
            );
        } catch (Throwable $e) {
            // Usually a configuration slip (APP_URL not the address people use), so leave a trail.
            Log::warning('Passkey registration failed: '.($e->getPrevious()?->getMessage() ?? $e->getMessage()), ['rp_id' => Config::getRelyingPartyId(), 'host' => $request->getHost()]);

            throw ValidationException::withMessages(['credential' => __('That passkey could not be added. Try again.')]);
        }

        return response()->json(['ok' => true]);
    }

    public function update(PasskeyRequest $request, int $passkey): RedirectResponse
    {
        $request->user()->passkeys()->findOrFail($passkey)->update(['name' => $request->input('name')]);

        return redirect()->route('security');
    }

    public function destroy(SecurityRequest $request, int $passkey): RedirectResponse
    {
        $request->user()->passkeys()->findOrFail($passkey)->delete();

        return redirect()->route('security')->with('message', __('Passkey removed.'));
    }

    private function ensureRoomForAnother(SecurityRequest|PasskeyRequest $request): void
    {
        if ($request->user()->passkeys()->count() >= PasskeyRequest::MAX_PER_USER) {
            throw ValidationException::withMessages(['credential' => __('You can have at most :n passkeys.', ['n' => PasskeyRequest::MAX_PER_USER])]);
        }
    }
}
