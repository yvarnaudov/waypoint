<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Icon from '../../components/Icon.vue';
import QrScanner from '../../components/QrScanner.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { getJson, postJson } from '../../lib/api';
import { askConfirm } from '../../lib/confirm';
import { toast } from '../../lib/toast';
import { __, url } from '../../lib/i18n';
import { createQueue, flushQueue, isRetryable } from '../../lib/offlineQueue';
import { concerns } from '../../lib/coalesce';
import { currentPosition } from '../../lib/geo';
import { locationProblem } from '../../lib/geoMessages';
import { parseQr } from '../../lib/qr';
import { useCompetitionUpdates } from '../../lib/realtime';
import { clock } from '../../lib/time';

const props = defineProps({
    competition: { type: Object, default: null },
    run: { type: Object, default: null },
    // Every live race the user is in; more than one shows a switcher.
    live: { type: Array, default: () => [] },
});

const base = computed(() => url(`/competitions/${props.competition?.id}`));
const isSequential = computed(() => props.competition?.type === 'sequential');
// When set, a scan only counts if the phone says it is this close to the checkpoint.
const geofence = computed(() => props.competition?.geofence_meters ?? null);
const locating = ref(false);

const page = usePage();
const userId = page.props.auth.user.id;

// Scans made without a connection wait on the phone and upload by themselves later (see lib/offlineQueue.js).
const queue = createQueue();
const waiting = ref(queue.list(userId).length);
const online = ref(navigator.onLine);
let syncing = false;
let deviceWarned = false; // the "wrong phone" notice is shown once per visit

const progress = ref(null);
const now = ref(Date.now());
const skew = ref(0); // server time minus phone time, so a wrong phone clock doesn't skew the timer
const scanning = ref(false);
const pending = ref(null); // { token, competition, checkpoint } waiting for the runner to confirm
const busy = ref(false);

let tick = null;
let syncTimer = null;

const started = computed(() => progress.value?.run ?? null);
const checkpoints = computed(() => progress.value?.checkpoints ?? []);
const doneCount = computed(() => checkpoints.value.filter((c) => c.scanned_at).length);
const remaining = computed(() => checkpoints.value.filter((c) => !c.scanned_at));
const finished = computed(() => !!started.value?.finished_at || (checkpoints.value.length > 0 && remaining.value.length === 0));
const lastCleared = computed(() => {
    const done = checkpoints.value.filter((c) => c.scanned_at).sort((a, b) => a.scanned_at.localeCompare(b.scanned_at));

    return done.length ? __('CP:n', { n: done[done.length - 1].order }) : '—';
});
// Sequential races have exactly one target; free-order races list everything still open.
const next = computed(() => (isSequential.value ? remaining.value.slice(0, 1) : remaining.value));

const elapsed = computed(() => {
    if (!started.value) return 0;
    if (finished.value) return progress.value.time;

    return (now.value + skew.value - new Date(started.value.started_at).getTime()) / 1000;
});
const timeLeft = computed(() => {
    const limit = progress.value?.time_limit_minutes;

    return limit && !finished.value ? Math.max(0, limit * 60 - elapsed.value) : null;
});

const say = toast;

async function refresh() {
    if (!props.competition) return;
    try {
        const data = await getJson(`${base.value}/progress`);
        skew.value = new Date(data.server_time).getTime() - Date.now();
        progress.value = data;
    } catch (e) {
        say('err', __('Could not refresh'), e.message);
    }
}

async function start() {
    busy.value = true;
    try {
        await postJson(`${base.value}/start`);
        router.reload({ only: ['run'], onSuccess: refresh });
    } catch (e) {
        say('err', __('Could not start'), e.message);
    } finally {
        busy.value = false;
    }
}

/** The phone's idea of "now", corrected by the server clock we saw last, so queued times are comparable to ours. */
const scannedAtNow = () => new Date(Date.now() + skew.value).toISOString();

function saveOffline(token, position = null) {
    const entry = queue.add({ userId, token, scannedAt: scannedAtNow(), position });
    waiting.value = queue.list(userId).length;

    if (entry) say('ok', __('Saved on your phone'), __('It uploads by itself as soon as you are back online.'));
    else say('err', __('Already saved'), __('This checkpoint is already waiting to upload.'));
}

async function sync() {
    if (syncing || !waiting.value || !navigator.onLine) return;
    syncing = true;

    try {
        const { done, failed, blocked } = await flushQueue(queue, userId, (entry) => postJson(url('/scans'), {
            token: entry.token,
            client_id: entry.id, // the server ignores a repeat of an id it has already recorded
            scanned_at: entry.scannedAt,
            ...(entry.position ?? {}), // where the phone was, for races that check it
        }));
        waiting.value = queue.list(userId).length;

        if (done.length) {
            say('ok', done.length > 1 ? __(':n checkpoints uploaded', { n: done.length }) : __('Checkpoint uploaded'), `+${done.reduce((sum, d) => sum + d.result.points_awarded, 0)} ${__('pts')}`);
            await refresh();
        }
        if (failed.length) say('err', __('A saved scan was refused'), failed[0].message);
        // The saved scans are kept, not lost. Tell the kid once, not every time the 15-second timer tries again.
        if (blocked && !deviceWarned) {
            deviceWarned = true;
            say('err', __('Your saved scans are waiting'), __('This is not the phone this run started on. Ask an organizer to reset your phone; the scans then upload with their original times.'));
        }
    } finally {
        syncing = false;
    }
}

async function onDetect(raw) {
    const code = parseQr(raw);
    if (!code) return say('err', __('Not a checkpoint code'), __('This QR code does not belong to this app.'));

    if (code.type === 'login') {
        // Switching accounts: hand over to the sign-in confirmation page.
        return router.visit(url(`/qr-login/${code.token}`));
    }

    // Races with a geofence need to know where the phone is right now. GPS works without signal, so this is done
    // before anything else and travels with the scan, even a queued one.
    let position = null;
    if (geofence.value) {
        locating.value = true;
        try {
            position = await currentPosition();
        } catch (e) {
            scanning.value = false;
            const { title, message } = locationProblem(e.reason);

            return say('err', title, message);
        } finally {
            locating.value = false;
        }
    }

    // No signal: we cannot show the checkpoint's name, but the scan itself is valid. Keep it and upload later.
    if (!navigator.onLine) {
        scanning.value = false;
        return saveOffline(code.token, position);
    }

    try {
        const preview = await getJson(url(`/scans/${code.token}`));
        pending.value = { token: code.token, position, ...preview };
        scanning.value = false;
    } catch (e) {
        scanning.value = false;
        if (isRetryable(e)) return saveOffline(code.token, position);

        say('err', __('Scan failed'), e.status === 403 ? __('You are not registered for this competition') : e.message);
    }
}

async function confirmScan() {
    busy.value = true;
    try {
        const result = await postJson(url('/scans'), { token: pending.value.token, ...(pending.value.position ?? {}) });
        say('ok', result.finished ? __('Course complete') : __('Checkpoint confirmed'), `+${result.points_awarded} ${__('pts')}`);
        pending.value = null;
        await refresh();
    } catch (e) {
        const { token, position } = pending.value;
        pending.value = null;

        // The connection dropped between the preview and the confirmation.
        if (isRetryable(e)) saveOffline(token, position);
        else say('err', __('Scan failed'), e.message);
    } finally {
        busy.value = false;
    }
}

function reveal(checkpoint) {
    askConfirm({
        title: __('Show location (−:n pts)', { n: checkpoint.location_penalty }),
        run: async () => {
            try {
                await postJson(url(`/checkpoints/${checkpoint.id}/reveal-location`));
                await refresh();
            } catch (e) {
                say('err', __('Could not show location'), e.message);
            }
        },
    });
}

function revealHint(checkpoint) {
    askConfirm({
        title: __('Show hint (−:n pts)', { n: checkpoint.hint_penalty }),
        run: async () => {
            try {
                await postJson(url(`/checkpoints/${checkpoint.id}/reveal-hint`));
                await refresh();
            } catch (e) {
                say('err', __('Could not show hint'), e.message);
            }
        },
    });
}

// Other runners' scans only matter for the ranking; refresh when something changes for this race.
if (props.competition) {
    useCompetitionUpdates(props.competition.id, (event) => {
        if (event.status) return router.reload({ only: ['competition', 'run'], onSuccess: refresh });
        // Other runners' scans do not change this phone's screen: refresh only for our own run (an organizer's
        // correction, the time limit) or when we cannot tell (reconnect, tab shown again, polling).
        if (props.run && !finished.value && concerns(event, userId)) refresh();
    });
}

const goOnline = () => { online.value = true; sync(); };
const goOffline = () => (online.value = false);
const onVisible = () => document.visibilityState === 'visible' && sync();

onMounted(() => {
    tick = setInterval(() => (now.value = Date.now()), 1000);
    syncTimer = setInterval(sync, 15_000); // covers a phone that regains signal without firing an `online` event
    window.addEventListener('online', goOnline);
    window.addEventListener('offline', goOffline);
    document.addEventListener('visibilitychange', onVisible);
    sync();
    if (props.run) refresh();
});
onBeforeUnmount(() => {
    clearInterval(tick);
    clearInterval(syncTimer);
    window.removeEventListener('online', goOnline);
    window.removeEventListener('offline', goOffline);
    document.removeEventListener('visibilitychange', onVisible);
});
</script>

<template>
    <AppLayout :title="__('My race')">
        <section v-if="!competition" class="wp-card flex flex-col items-center gap-3 p-8 text-center lg:mx-auto lg:w-full lg:max-w-lg">
            <Icon name="flag" :size="30" class="text-faint" />
            <p class="text-muted">{{ __('You are not in a live competition right now.') }}</p>
            <Link :href="url('/competitions?tab=open')" class="wp-btn wp-btn-ghost h-10 px-4 text-sm">{{ __('Find a competition') }}</Link>
        </section>

        <template v-else>
            <nav v-if="live.length > 1" class="flex gap-2 overflow-x-auto pb-1" :aria-label="__('Live competitions')">
                <Link
                    v-for="c in live"
                    :key="c.id"
                    :href="url(`/run?competition=${c.id}`)"
                    :preserve-state="false"
                    class="shrink-0 rounded-full border px-3.5 py-1.5 text-sm font-semibold"
                    :class="c.id === competition.id ? 'border-accent/50 bg-accent/10 text-heading' : 'border-line text-muted hover:text-body'"
                    :aria-current="c.id === competition.id ? 'page' : null"
                >
                    {{ c.name }}
                </Link>
            </nav>

            <header class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-xs font-semibold text-faint">{{ competition.name }}</p>
                    <p v-if="$page.props.auth.user" class="truncate font-display text-lg font-bold text-heading">{{ $page.props.auth.user.name }}</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1.5">
                    <span
                        v-if="run && !finished"
                        class="flex items-center gap-1.5 rounded-full border border-accent/30 bg-accent/10 px-2.5 py-1 text-xs font-bold text-accent-strong"
                    >
                        <span class="size-1.5 rounded-full bg-accent" style="animation: ori-pulse 1.6s ease-in-out infinite" />{{ __('ON COURSE') }}
                    </span>
                    <span
                        v-if="waiting"
                        class="flex items-center gap-1.5 rounded-full border border-amber/40 bg-amber/10 px-2.5 py-1 text-xs font-bold text-amber"
                    >
                        <Icon name="clock" :size="12" :sw="2.4" />{{ __(':n waiting to upload', { n: waiting }) }}
                    </span>
                </div>
            </header>

            <p v-if="!online" class="flex items-start gap-2.5 rounded-xl border border-amber/40 bg-amber/10 p-3 text-[13px] text-amber" role="status">
                <Icon name="alert" :size="17" class="mt-0.5" />
                <span>{{ __('You are offline. Keep going: scans are saved on your phone and upload when you are back online.') }}</span>
            </p>

            <section v-if="!run" class="wp-card flex flex-col gap-4 p-6 text-center lg:mx-auto lg:w-full lg:max-w-lg">
                <Icon name="flagstart" :size="30" class="mx-auto text-accent-strong" />
                <p class="text-muted">
                    {{ competition.start_mode === 'mass' ? __('The race is on. Join now: your clock is the shared race clock.') : __('Ready? Your clock starts when you tap Start.') }}
                </p>
                <button class="wp-btn wp-btn-primary h-14 text-lg" :disabled="busy" @click="start">
                    {{ competition.start_mode === 'mass' ? __('Join the race') : __('Start the competition') }}
                </button>
            </section>

            <div v-else-if="progress" class="grid items-start gap-4 lg:grid-cols-2 lg:gap-6">
                <!-- Left on a desktop: the clock and how it is going. -->
                <div class="flex flex-col gap-4 lg:gap-6">
                <section class="relative overflow-hidden rounded-[20px] border border-line-2 p-5" style="background: linear-gradient(165deg, var(--wp-surface-2), var(--wp-surface))">
                    <span class="pointer-events-none absolute inset-0" style="background: radial-gradient(300px 120px at 100% 0%, color-mix(in oklab, var(--wp-green) 16%, transparent), transparent)" />
                    <div class="relative">
                        <p class="wp-microlabel">{{ timeLeft !== null ? __('Time left') : __('Elapsed time') }}</p>
                        <p
                            class="mt-2 font-mono text-[52px] font-bold leading-none tracking-tight tabular-nums"
                            :class="timeLeft !== null && timeLeft < 60 ? 'text-danger' : 'text-heading'"
                        >
                            {{ clock(timeLeft ?? elapsed) }}
                        </p>

                        <div class="mt-5 grid grid-cols-3 gap-2.5">
                            <div class="rounded-xl border border-line bg-field p-2.5">
                                <p class="wp-microlabel">{{ __('Last cleared') }}</p>
                                <p class="mt-1.5 flex items-center gap-1.5 font-mono text-[17px] font-bold text-body"><Icon name="circlecheck" :size="15" class="text-accent-strong" />{{ lastCleared }}</p>
                            </div>
                            <div class="rounded-xl border border-line bg-field p-2.5">
                                <p class="wp-microlabel">{{ __('Progress') }}</p>
                                <p class="mt-1.5 font-mono text-[17px] font-bold text-body">{{ doneCount }}<span class="text-xs font-medium text-dim"> /{{ checkpoints.length }}</span></p>
                            </div>
                            <div class="rounded-xl border border-line bg-field p-2.5">
                                <p class="wp-microlabel">{{ __('Score') }}</p>
                                <p class="mt-1.5 font-mono text-[17px] font-bold text-body">{{ progress.score }}</p>
                            </div>
                        </div>

                        <div class="mt-4 flex gap-1.5">
                            <span
                                v-for="cp in checkpoints"
                                :key="cp.id"
                                class="h-1.5 flex-1 rounded-full"
                                :class="cp.scanned_at ? 'bg-accent' : isSequential && cp.id === next[0]?.id ? 'bg-amber' : 'bg-line-2'"
                            />
                        </div>
                    </div>
                </section>

                </div>

                <!-- Right on a desktop: what to do next, and the scan button. -->
                <div class="flex flex-col gap-4 lg:gap-6">
                <section v-if="finished" class="wp-card border-accent/40 p-6 text-center">
                    <Icon name="trophy" :size="30" class="mx-auto text-gold" />
                    <p class="mt-2 font-display text-lg font-bold text-heading">{{ __('Course complete') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('Total time') }}: <span class="font-mono">{{ clock(progress.time) }}</span><span class="ml-3">{{ progress.score }} {{ __('pts') }}</span></p>
                    <Link :href="base" class="wp-btn wp-btn-ghost mt-4 h-10 px-4 text-sm">{{ __('See the ranking') }}</Link>
                </section>

                <section v-else class="flex flex-col gap-3">
                    <h2 class="wp-microlabel flex items-center gap-1.5 text-sky">
                        <Icon name="navigation" :size="13" :sw="2.4" />{{ isSequential ? __('Next objective') : __('Remaining checkpoints') }}
                    </h2>
                    <p v-if="geofence" class="-mt-1 flex items-center gap-1.5 text-xs text-dim">
                        <Icon name="mappin" :size="13" />{{ __('You must be within :n m of a checkpoint to scan it. Keep location on.', { n: geofence }) }}
                    </p>
                    <article v-for="cp in next" :key="cp.id" class="wp-card overflow-hidden">
                        <div class="flex items-center justify-between border-b border-line px-4 py-3" style="background: color-mix(in oklab, var(--wp-blue) 6%, transparent)">
                            <span class="rounded-md border border-line-2 bg-field px-2.5 py-0.5 text-xs font-bold tabular-nums text-body">{{ __('CP:n', { n: cp.order }) }}</span>
                            <span class="font-mono text-xs text-dim">{{ cp.points }} {{ __('pts') }}</span>
                        </div>
                        <div class="p-4">
                            <p class="text-[15px] leading-relaxed text-body">{{ cp.clue ?? '' }}</p>
                            <p v-if="cp.hint" class="mt-3 rounded-lg border border-line bg-field px-3 py-2 text-sm leading-relaxed text-body">
                                <span class="font-semibold">{{ __('Hint') }}:</span> {{ cp.hint }}
                            </p>
                            <button v-else-if="cp.hint_available" class="wp-btn wp-btn-ghost mt-3 h-9 px-3 text-[13px]" @click="revealHint(cp)">
                                <Icon name="compass" :size="14" />{{ __('Show hint (−:n pts)', { n: cp.hint_penalty }) }}
                            </button>
                            <p v-if="cp.lat !== null" class="mt-3 flex items-center gap-1.5 font-mono text-xs text-sky"><Icon name="mappin" :size="14" />{{ cp.lat }}, {{ cp.lon }}</p>
                            <button v-else-if="cp.location_hidden" class="wp-btn wp-btn-ghost mt-3 h-9 px-3 text-[13px]" @click="reveal(cp)">
                                <Icon name="mappin" :size="14" />{{ __('Show location (−:n pts)', { n: cp.location_penalty }) }}
                            </button>
                        </div>
                    </article>
                </section>

                <button v-if="!finished" class="wp-btn wp-btn-primary sticky bottom-24 h-14 text-lg font-bold md:bottom-4 lg:static" style="box-shadow: 0 10px 30px -8px color-mix(in oklab, var(--wp-green) 50%, transparent)" @click="scanning = true">
                    <Icon name="qr" :size="22" />{{ __('Scan QR code') }}
                </button>
                </div>
            </div>
        </template>

        <QrScanner v-if="scanning" :paused="busy || locating" @detect="onDetect" @close="scanning = false" />

        <p v-if="locating" class="fixed inset-x-4 top-20 z-[60] mx-auto flex max-w-sm items-center justify-center gap-2 rounded-xl border border-line bg-surface p-3 text-sm font-semibold text-heading" role="status" style="box-shadow: var(--wp-shadow)">
            <Icon name="mappin" :size="16" class="text-accent-strong" />{{ __('Getting your location…') }}
        </p>

        <div v-if="pending" class="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-4 md:items-center">
            <div class="wp-card w-full max-w-lg p-5" style="box-shadow: var(--wp-shadow)">
                <p class="text-sm text-muted">{{ pending.competition }}</p>
                <h2 class="mt-1 min-w-0 break-words font-display text-xl font-semibold text-heading" style="overflow-wrap: break-word; min-width: 0">{{ pending.checkpoint }}</h2>
                <div class="mt-5 flex gap-3">
                    <button class="wp-btn wp-btn-ghost h-12 flex-1" @click="pending = null">{{ __('Cancel') }}</button>
                    <button class="wp-btn wp-btn-primary h-12 flex-1 disabled:opacity-60" :disabled="busy" @click="confirmScan">{{ __('Register') }}</button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
h1, h2 { overflow-wrap: break-word; min-width: 0; }
</style>
