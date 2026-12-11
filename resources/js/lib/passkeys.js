import { __, url } from './i18n';
import { rpIdMatches } from './rpId';
import { getJson, postJson } from './api';

/**
 * Passkeys use the browser's own WebAuthn API: the server hands over options as JSON, the browser asks the person to
 * confirm with their device, and the signed answer goes back as JSON. `parse…OptionsFromJSON` and `toJSON` are what
 * make that a straight pass-through, so a browser without them (older than 2025) simply does not see passkey buttons.
 */
export const passkeysSupported = () =>
    typeof window !== 'undefined' &&
    !!window.PublicKeyCredential &&
    typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function' &&
    typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function';

/** True when the person closed the browser's dialog instead of confirming: not an error worth showing. */
export const wasCancelled = (error) => ['NotAllowedError', 'AbortError'].includes(error?.name);

/** Fails early, and says which address to use, when this page is not the address the passkeys belong to. */
function requireRightAddress(rpId) {
    if (!rpIdMatches(window.location.hostname, rpId)) {
        throw Object.assign(new Error('Wrong address for passkeys'), { name: 'WrongAddress', rpId });
    }
}

/** Words for a failed passkey step, or null when the person simply closed the browser's dialog. */
export function passkeyErrorMessage(error, fallback) {
    if (wasCancelled(error)) return null;

    console.warn('Passkey failed:', error);

    if (error.name === 'WrongAddress') return __('Passkeys only work at :host. Open the site from that address.', { host: error.rpId });
    if (error.name === 'SecurityError') return __('This address cannot be used for passkeys. Open the site from its official https address.');
    if (error.name === 'NotSupportedError') return __('This device cannot create that kind of passkey.');

    return error.data?.errors?.credential?.[0] ?? fallback;
}

/** Creates a passkey for the signed-in user. */
export async function createPasskey(name) {
    const options = await postJson(url('/profile/security/passkeys/options'));
    requireRightAddress(options.rp.id);
    const credential = await navigator.credentials.create({ publicKey: PublicKeyCredential.parseCreationOptionsFromJSON(options) });

    return postJson(url('/profile/security/passkeys'), { name, credential: credential.toJSON() });
}

/** Signs in with any passkey the device offers. Resolves with the address to go to next. */
export async function signInWithPasskey(remember) {
    const options = await getJson(url('/passkeys/options'));
    requireRightAddress(options.rpId);
    const credential = await navigator.credentials.get({ publicKey: PublicKeyCredential.parseRequestOptionsFromJSON(options) });

    return postJson(url('/passkeys/login'), { credential: credential.toJSON(), remember });
}
