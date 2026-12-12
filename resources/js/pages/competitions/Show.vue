<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import PageHeader from '../../components/PageHeader.vue';
import ActionMenu from '../../components/ActionMenu.vue';
import Badge from '../../components/Badge.vue';
import CheckpointMatrix from '../../components/CheckpointMatrix.vue';
import EmptyState from '../../components/EmptyState.vue';
import Icon from '../../components/Icon.vue';
import Leaderboard from '../../components/Leaderboard.vue';
import SectionHeader from '../../components/SectionHeader.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { getJson, postJson } from '../../lib/api';
import { askConfirm } from '../../lib/confirm';
import { toast } from '../../lib/toast';
import { __, url } from '../../lib/i18n';
import { useCompetitionUpdates } from '../../lib/realtime';
import { concerns } from '../../lib/coalesce';
import { statusMeta } from '../../lib/status';
import { clock } from '../../lib/time';
import OrganizationContact from '../../components/OrganizationContact.vue';

const props = defineProps({
    competition: { type: Object, required: true },
    registered: { type: Boolean, required: true },
    competitors: { type: Array, default: () => [] }, // everyone registered: id and name only
    run: { type: Object, default: null },
    contact: { type: Object, default: null }, // multi-tenant sites: how to reach the organization, if it said
    canManage: { type: Boolean, default: false },
    statusTransitions: { type: Array, default: () => [] },
});

const base = computed(() => url(`/competitions/${props.competition.id}`));
const userId = usePage().props.auth.user.id;
const live = computed(() => props.competition.status === 'started');
const open = computed(() => props.competition.status === 'active');
const meta = computed(() => statusMeta(props.competition.status));
const hasRaceControl = computed(() => live.value || props.competition.status === 'finished');
const sequential = computed(() => props.competition.type === 'sequential');
const when = computed(() => new Date(props.competition.date).toLocaleString(document.documentElement.lang, { dateStyle: 'medium', timeStyle: 'short' }));

const registerForm = useForm({});
const startForm = useForm({});
const register = () => registerForm.post(`${base.value}/register`, { preserveScroll: true });
const start = () => startForm.post(`${base.value}/start`, { preserveScroll: true, onSuccess: () => refresh() });

const progress = ref(null);
const standings = ref(null);

// Registered runners who have no run yet. Before anyone starts this is the whole list, and it takes the ranking's place.
const started = computed(() => new Set((standings.value?.ranking ?? []).map((r) => r.user_id)));
const waiting = computed(() => props.competitors.filter((c) => !started.value.has(c.id)));
const anyoneStarted = computed(() => started.value.size > 0);

async function refresh({ withProgress = true } = {}) {
    try {
        if (withProgress && (props.run || live.value)) progress.value = await getJson(`${base.value}/progress`);
        standings.value = await getJson(`${base.value}/ranking`);
    } catch (e) {
        toast('err', e.message);
    }
}

function revealHint(checkpoint) {
    askConfirm({
        title: __('Show hint (−:n pts)', { n: checkpoint.hint_penalty }),
        run: async () => {
            try {
                await postJson(url(`/checkpoints/${checkpoint.id}/reveal-hint`));
                await refresh();
            } catch (e) {
                toast('err', e.message);
            }
        },
    });
}

function reveal(checkpoint) {
    askConfirm({
        title: __('Show location (−:n pts)', { n: checkpoint.location_penalty }),
        run: async () => {
            try {
                await postJson(url(`/checkpoints/${checkpoint.id}/reveal-location`));
                await refresh();
            } catch (e) {
                toast('err', e.message);
            }
        },
    });
}

// Where the race can go next comes from the server (undoing a start is only offered while nobody has started a run).
const undoingStart = (status) => props.competition.status === 'started' && status === 'active';
const statusLabel = (status) => (undoingStart(status) ? __('Undo the start') : __(status));
const changeStatus = (status) =>
    askConfirm({
        title: undoingStart(status) ? __('Undo the start?') : __('Change status to :status?', { status: __(status) }),
        message: undoingStart(status)
            ? __('Nobody has started yet. The race goes back to open, and it can be started again later.')
            : { started: __('Runners will be able to start and scan checkpoints. The rules and course become locked.'), finished: __('The race will be closed and no more scans will be accepted.') }[status],
        confirmLabel: __('Confirm'),
        danger: status === 'finished',
        run: () => router.put(`${base.value}/status`, { status }, { preserveScroll: true }),
    });

// Pushed by Reverb; falls back to polling if the socket is down. A status change also reloads the page props.
useCompetitionUpdates(props.competition.id, (event) => {
    // Someone registered or left; a reconnect or a returning tab may have missed that too.
    if (event.competitors || event.reason) router.reload({ only: ['competition', 'competitors'] });
    if (event.status) router.reload({ only: ['competition', 'registered', 'run', 'statusTransitions'], onSuccess: () => refresh() });
    // The ranking changes with every scan; my own progress only when the burst was about me.
    else refresh({ withProgress: concerns(event, userId) });
});

onMounted(refresh);
</script>

<template>
    <AppLayout :title="competition.name">
        <PageHeader :back-href="url('/competitions')" :back-label="__('Back to the list')" />

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-6">
        <!-- Left on a desktop: the race itself and my own progress. -->
        <div class="flex flex-col gap-4 lg:sticky lg:top-8 lg:gap-6">
        <section class="wp-card p-4 lg:p-6">
            <Badge :label="meta.label" :color="meta.color" :bg="meta.bg" :icon="meta.icon" />
            <h1 class="mt-3 font-display text-[22px] font-bold leading-tight tracking-tight text-heading lg:text-3xl">{{ competition.name }}</h1>
            <p v-if="competition.organization" class="mt-1 text-sm font-medium text-muted">{{ competition.organization }}</p>
            <OrganizationContact :contact="contact" class="mt-1" />
            <p class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-muted">
                <span class="flex items-center gap-1.5"><Icon name="calendar" :size="14" />{{ when }}</span>
                <span class="flex items-center gap-1.5"><Icon name="mappin" :size="14" />{{ __(':n checkpoints', { n: competition.checkpoints_count }) }}</span>
                <span class="flex items-center gap-1.5"><Icon name="users" :size="14" />{{ competition.competitors_count }}</span>
                <span class="flex items-center gap-1.5"><Icon name="route" :size="14" />{{ sequential ? __('One by one') : __('Any order') }}</span>
                <span v-if="competition.time_limit_minutes" class="flex items-center gap-1.5"><Icon name="timer" :size="14" />{{ __(':n min', { n: competition.time_limit_minutes }) }}</span>
                <span v-if="competition.geofence_meters" class="flex items-center gap-1.5"><Icon name="navigation" :size="14" />{{ __('Scan within :n m', { n: competition.geofence_meters }) }}</span>
            </p>
            <p v-if="competition.description" class="mt-3 whitespace-pre-line text-sm text-body-2">{{ competition.description }}</p>

            <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap lg:flex-col">
                <button v-if="open && !registered" class="wp-btn wp-btn-primary h-12" :disabled="registerForm.processing" @click="register">
                    <Icon name="plus" :size="18" />{{ __('Register for competition') }}
                </button>
                <p v-if="registered && open" class="flex items-center gap-2 text-sm font-semibold text-accent-strong"><Icon name="circlecheck" :size="17" />{{ __('You are registered') }}</p>
                <button v-if="live && registered && !run" class="wp-btn wp-btn-primary h-12" :disabled="startForm.processing" @click="start">
                    <Icon name="flagstart" :size="18" />{{ competition.start_mode === 'mass' ? __('Join the race') : __('Start the competition') }}
                </button>
                <Link v-if="live && registered && run && !run.finished_at" :href="url('/run')" class="wp-btn wp-btn-primary h-12">
                    <Icon name="qr" :size="18" />{{ __('My race') }}
                </Link>
            </div>

            <div v-if="canManage" class="mt-4 flex items-center justify-between gap-2 border-t border-line pt-3">
                <!-- Race control is the organizer's main tool once the race is on; before that, editing is. -->
                <Link v-if="hasRaceControl" :href="url(`/administration/competitions/${competition.id}/race-control`)" class="wp-link py-2 text-sm">{{ __('Race control') }}</Link>
                <Link v-else :href="url(`/administration/competitions/${competition.id}/edit`)" class="wp-link py-2 text-sm">{{ __('Edit') }}</Link>

                <ActionMenu v-if="hasRaceControl || statusTransitions.length">
                    <Link v-if="hasRaceControl" :href="url(`/administration/competitions/${competition.id}/edit`)" role="menuitem" class="rounded-lg px-3 py-2 text-sm text-body hover:bg-surface-2">{{ __('Edit') }}</Link>
                    <template v-if="statusTransitions.length">
                        <hr v-if="hasRaceControl" class="my-1 border-line" />
                        <button
                            v-for="status in statusTransitions"
                            :key="status"
                            type="button"
                            role="menuitem"
                            class="flex items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-body hover:bg-surface-2"
                            @click="changeStatus(status)"
                        >
                            <Icon :name="statusMeta(status).icon" :size="14" :style="{ color: statusMeta(status).color }" />{{ statusLabel(status) }}
                        </button>
                    </template>
                </ActionMenu>
            </div>
        </section>

        <template v-if="progress?.run">
            <SectionHeader :title="__('My progress')" :count="`${progress.score} ${__('pts')}, ${clock(progress.time)}`" />
            <ol class="flex flex-col gap-2 lg:max-h-[55vh] lg:overflow-y-auto lg:pr-1">
                <li v-for="cp in progress.checkpoints" :key="cp.id" class="wp-card p-3.5" :class="{ 'opacity-50': !cp.unlocked }">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-semibold text-heading"><span class="mr-1.5 text-xs tabular-nums text-dim">{{ __('CP:n', { n: cp.order }) }}</span>{{ cp.name ?? '???' }}</span>
                        <span v-if="cp.scanned_at" class="flex items-center gap-1 font-mono text-[13px] font-semibold text-accent-strong"><Icon name="check" :size="15" :sw="3" />+{{ cp.points_awarded }}</span>
                        <span v-else class="font-mono text-[12px] text-dim">{{ cp.points }} {{ __('pts') }}</span>
                    </div>
                    <p v-if="cp.clue" class="mt-1.5 text-sm text-muted">{{ cp.clue }}</p>
                    <p v-if="cp.hint" class="mt-1.5 text-sm text-muted"><span class="font-semibold">{{ __('Hint') }}:</span> {{ cp.hint }}</p>
                    <button v-else-if="cp.hint_available" class="mt-2 mr-4 text-sm font-semibold text-accent-strong" @click="revealHint(cp)">
                        {{ __('Show hint (−:n pts)', { n: cp.hint_penalty }) }}
                    </button>
                    <p v-if="cp.lat !== null" class="mt-1.5 flex items-center gap-1 font-mono text-xs text-dim"><Icon name="mappin" :size="13" />{{ cp.lat }}, {{ cp.lon }}</p>
                    <button v-if="cp.location_hidden && !cp.scanned_at" class="mt-2 text-sm font-semibold text-accent-strong" @click="reveal(cp)">
                        {{ __('Show location (−:n pts)', { n: cp.location_penalty }) }}
                    </button>
                </li>
            </ol>
        </template>
        </div>

        <!-- Right on a desktop: the live ranking and the checkpoint grid. -->
        <div class="flex min-w-0 flex-col gap-4 lg:gap-6">
        <template v-if="standings && anyoneStarted">
            <SectionHeader :title="__('Ranking')" :live="live" :count="standings.ranking.length" />
            <Leaderboard :rows="standings.ranking" :total="standings.checkpoints.length" />

            <template v-if="standings.checkpoints.length">
                <SectionHeader :title="__('Checkpoint progress')" />
                <CheckpointMatrix :checkpoints="standings.checkpoints" :rows="standings.ranking" :sequential="sequential" />
            </template>
        </template>

        <!-- Before the start: everyone registered. Once runners are out: those who have not set off yet. -->
        <template v-if="!anyoneStarted || waiting.length">
            <SectionHeader :title="!anyoneStarted ? __('Registered runners') : competition.status === 'finished' ? __('Did not start') : __('Not started yet')" :count="waiting.length" />
            <!-- Built like the leaderboard: the same card, row height, number box and highlight for my own row. -->
            <div v-if="waiting.length" class="wp-card overflow-hidden">
                <div class="wp-microlabel hidden border-b border-line px-5 py-3 md:grid md:grid-cols-[44px_minmax(0,1fr)] md:gap-4" aria-hidden="true">
                    <span>№</span>
                    <span>{{ __('Runner') }}</span>
                </div>
                <ol>
                    <li
                        v-for="(c, i) in waiting"
                        :key="c.id"
                        class="flex items-center gap-3 border-b border-line px-3.5 py-3 last:border-b-0 md:grid md:grid-cols-[44px_minmax(0,1fr)] md:gap-4 md:px-5"
                        :class="{ 'bg-accent/5': c.id === userId }"
                        :style="{ borderLeft: `3px solid ${c.id === userId ? 'var(--wp-green-bright)' : 'transparent'}` }"
                    >
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-field font-mono text-[13px] font-bold text-muted">{{ i + 1 }}</span>
                        <p class="flex min-w-0 items-center gap-2">
                            <span class="truncate text-sm font-semibold text-body">{{ c.name }}</span>
                            <span v-if="c.id === userId" class="shrink-0 rounded bg-accent px-1.5 py-0.5 text-xs font-bold text-on-accent">{{ __('YOU') }}</span>
                        </p>
                    </li>
                </ol>
            </div>
            <EmptyState v-else icon="users">{{ __('Nobody has registered yet.') }}</EmptyState>
        </template>
        </div>
        </div>
    </AppLayout>
</template>
