/**
 * Scans made without a connection wait here, on the phone, and are uploaded later with the time they were made.
 *
 * The queue lives in localStorage (it holds a handful of tiny entries) and is keyed by user, so one phone shared by
 * two kids never uploads one kid's scans as the other's. Each entry has its own id; the server uses it to make
 * uploading the same scan twice harmless, which is what makes retrying safe.
 */
const KEY = 'waypoint.scanQueue.v1';

/** RFC 4122 v4 id. `crypto.randomUUID` only exists on HTTPS/localhost, but `getRandomValues` works anywhere. */
export function newId() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();

    const b = globalThis.crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');

    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

/** True when a request failed because of the connection or a temporary server state, so it should be retried later. */
export function isRetryable(error) {
    const status = error?.status;

    // No status at all means fetch itself failed (offline, DNS, timeout). 419 is an expired CSRF token, 429 throttling.
    return status === undefined || status === 0 || status >= 500 || status === 419 || status === 429 || status === 401;
}

/**
 * Refusals that are about the phone, not the scan: an organizer can fix them ("reset phone"), after which the very
 * same scan, with its original time, is valid. They keep the scan waiting instead of dropping it.
 */
const DEVICE_PROBLEMS = ['device_mismatch', 'device_missing'];

export function createQueue(storage = globalThis.localStorage) {
    const read = () => {
        try {
            const items = JSON.parse(storage.getItem(KEY) ?? '[]');

            return Array.isArray(items) ? items : [];
        } catch {
            return []; // corrupt or blocked storage: behave as empty rather than break the race screen
        }
    };
    const write = (items) => {
        try {
            storage.setItem(KEY, JSON.stringify(items));
        } catch {
            // storage full or blocked; nothing more we can do
        }
    };

    return {
        /** The user's waiting scans, oldest first: they must be uploaded in the order they happened. */
        list: (userId) => read().filter((e) => e.userId === userId).sort((a, b) => a.scannedAt.localeCompare(b.scannedAt)),

        /**
         * Adds a scan unless the same checkpoint is already waiting. Returns the entry, or null for a duplicate.
         * `position` ({lat, lon, accuracy}) is kept only for races that check where you are, and leaves the phone
         * only as part of this scan's upload.
         */
        add({ userId, token, scannedAt, position = null }) {
            const items = read();
            if (items.some((e) => e.userId === userId && e.token === token)) return null;

            const entry = { id: newId(), userId, token, scannedAt, ...(position ? { position } : {}) };
            write([...items, entry]);

            return entry;
        },

        remove: (id) => write(read().filter((e) => e.id !== id)),
    };
}

/**
 * Uploads a user's waiting scans one at a time, oldest first, using `send(entry)`.
 *
 * - success: the scan leaves the queue;
 * - the server refused it for a real reason (wrong order, run closed...): it also leaves the queue, and is reported
 *   in `failed`, because sending it again can never succeed;
 * - a connection problem: stop right there and keep everything not yet confirmed, to try again later;
 * - the server says this is not the phone the run is bound to: also stop and keep everything, and report it in
 *   `blocked`, because an organizer can reset the phone and then these scans upload with their original times.
 *
 * @returns {Promise<{done: Array, failed: Array, stopped: boolean, blocked: string|null}>}
 */
export async function flushQueue(queue, userId, send) {
    const done = [];
    const failed = [];

    for (const entry of queue.list(userId)) {
        try {
            done.push({ entry, result: await send(entry) });
            queue.remove(entry.id);
        } catch (error) {
            if (isRetryable(error)) return { done, failed, stopped: true, blocked: null };
            if (DEVICE_PROBLEMS.includes(error.data?.code)) return { done, failed, stopped: true, blocked: error.data.code };

            queue.remove(entry.id);
            failed.push({ entry, message: error.message, code: error.data?.code ?? null });
        }
    }

    return { done, failed, stopped: false, blocked: null };
}
