import { router } from '@inertiajs/vue3';
import { askConfirm } from './confirm';
import { __, url } from './i18n';
import { clearOfflineCaches, waitingScans } from './offline';

/**
 * Signs the current user out. Scans still waiting on this phone are kept (they upload the next time this person signs
 * in), but the person is asked first. Cached pages belong to them and are dropped.
 */
export async function signOut(userId) {
    const waiting = waitingScans(userId);

    const proceed = async () => {
        await clearOfflineCaches();
        router.post(url('/logout'));
    };

    if (!waiting) return proceed();

    askConfirm({
        title: __('You have :n scans waiting to upload. Sign out anyway? They will upload when you sign in again.', { n: waiting }),
        confirmLabel: __('Sign out'),
        run: proceed,
    });
}
