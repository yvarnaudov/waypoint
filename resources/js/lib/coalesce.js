/**
 * Gathers a burst of events into one call, at most once every `ms`.
 *
 * Unlike a debounce, a steady stream cannot starve it: the first event of a burst starts the clock and later ones
 * join that call instead of restarting it. A busy race with a scan every second still refreshes every `ms`.
 *
 * The call receives one merged event: the fields of the latest event, plus `userIds` (everyone the burst was about)
 * `status` (the last status change in it, if any) and `competitors` (true if anyone registered or left), so a page can
 * tell whether the burst concerned its own user and what it needs to reload.
 *
 * @returns {{push: (event: object) => void, cancel: () => void}}
 */
export function coalesce(fn, ms) {
    let timer = null;
    let pending = null;

    const flush = () => {
        const merged = pending;
        timer = null;
        pending = null;
        fn(merged);
    };

    return {
        push(event = {}) {
            const previous = pending ?? { userIds: [] };
            const userIds = event.user_id && !previous.userIds.includes(event.user_id) ? [...previous.userIds, event.user_id] : previous.userIds;

            pending = { ...previous, ...event, userIds, status: event.status ?? previous.status, competitors: event.competitors || previous.competitors };
            timer ??= setTimeout(flush, ms);
        },
        cancel() {
            clearTimeout(timer);
            timer = null;
            pending = null;
        },
    };
}

/** True when a merged event may concern `userId`: it names them, or it is not about one runner (status, reconnect, poll). */
export function concerns(event, userId) {
    return !event?.userIds?.length || event.status !== undefined || event.userIds.includes(userId);
}
