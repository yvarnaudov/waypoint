import { createQueue } from './offlineQueue';

const CACHES = ['waypoint-pages', 'waypoint-progress'];
const USER_KEY = 'waypoint.lastUser';

/** Forget the pages and progress the service worker kept for offline use. */
export async function clearOfflineCaches() {
    try {
        await Promise.all(CACHES.map((name) => caches.delete(name)));
    } catch {
        // no Cache API (very old browser, or private mode): nothing was cached
    }
}

/**
 * Cached pages carry a person's name and results, and a phone may be passed between kids. When the signed-in user
 * changes, drop the previous user's cached pages. (Their queued scans stay: they are keyed by user and upload when
 * that person is signed in again.)
 */
export async function syncIdentity(userId) {
    try {
        if (localStorage.getItem(USER_KEY) === userId) return;
        await clearOfflineCaches();
        localStorage.setItem(USER_KEY, userId);
    } catch {
        // storage unavailable: skip
    }
}

/** How many scans are still waiting on this phone for this user. */
export function waitingScans(userId) {
    return createQueue().list(userId).length;
}
