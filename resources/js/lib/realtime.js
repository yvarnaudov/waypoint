import { onBeforeUnmount, onMounted, ref } from 'vue';
import { coalesce } from './coalesce';

const EVENTS = ['.run.started', '.scan.recorded', '.run.finished', '.status.changed', '.competitors.changed'];

/**
 * Keeps a page fresh. Subscribes to a competition's private channel and calls `onChange(event)` when anything
 * happens. Events are coalesced (see `coalesce`): at most one call every `intervalMs`, carrying `userIds` (whose runs
 * changed) and `status`, so a phone can skip a refresh that was only about other runners.
 *
 * Safety nets so a missed push never leaves a kid looking at stale data: refresh when the socket (re)connects
 * and when the tab becomes visible again, and poll every `fallbackSeconds` while the socket is not connected
 * (or when Reverb isn't configured at all).
 *
 * @returns {{connected: import('vue').Ref<boolean>}}
 */
export function useCompetitionUpdates(competitionId, onChange, { fallbackSeconds = 15, intervalMs = 1500 } = {}) {
    const connected = ref(false);
    let channelName = null;
    let pollTimer = null;
    let connection = null;

    const updates = coalesce(onChange, intervalMs);
    const trigger = (event) => updates.push(event);
    const onVisible = () => document.visibilityState === 'visible' && trigger({ reason: 'visible' });
    const onState = ({ current }) => {
        const wasConnected = connected.value;
        connected.value = current === 'connected';
        if (connected.value && !wasConnected) trigger({ reason: 'connected' });
    };

    onMounted(() => {
        const echo = window.Echo;

        if (echo) {
            channelName = `competition.${competitionId}`;
            const channel = echo.private(channelName);
            EVENTS.forEach((name) => channel.listen(name, trigger));

            connection = echo.connector?.pusher?.connection;
            connection?.bind('state_change', onState);
            connected.value = connection?.state === 'connected';
        }

        document.addEventListener('visibilitychange', onVisible);
        pollTimer = setInterval(() => !connected.value && onChange({ reason: 'poll', userIds: [] }), fallbackSeconds * 1000);
    });

    onBeforeUnmount(() => {
        updates.cancel();
        clearInterval(pollTimer);
        document.removeEventListener('visibilitychange', onVisible);
        connection?.unbind('state_change', onState);
        if (channelName) window.Echo?.leave(channelName);
    });

    return { connected };
}
