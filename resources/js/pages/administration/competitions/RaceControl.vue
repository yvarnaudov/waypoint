<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '../../../components/Badge.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import Icon from '../../../components/Icon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import PageHeader from '../../../components/PageHeader.vue';
import TextAreaField from '../../../components/TextAreaField.vue';
import TextField from '../../../components/TextField.vue';
import SectionHeader from '../../../components/SectionHeader.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { __, url } from '../../../lib/i18n';
import { useCompetitionUpdates } from '../../../lib/realtime';
import { statusMeta } from '../../../lib/status';
import { clock, fromLocalInput } from '../../../lib/time';

const props = defineProps({
    competition: { type: Object, required: true },
    ranking: { type: Array, required: true },
    checkpoints: { type: Array, required: true },
    corrections: { type: Array, required: true },
});

const live = computed(() => props.competition.status === 'started');
const meta = computed(() => statusMeta(props.competition.status));

// A running race has one way forward: finish it. Everyone still on the course is closed out; their scans stay.
const request = ref(null);
const finishRace = () => {
    request.value = {
        title: __('Finish the competition?'),
        message: __('Everyone still on the course is finished and their scans stay. This cannot be undone.'),
        confirmLabel: __('Finish'),
        danger: true,
        run: () => router.put(url(`/competitions/${props.competition.id}/status`), { status: 'finished' }, { preserveScroll: true }),
    };
};

// Pushed over Reverb; polls while the socket is down.
useCompetitionUpdates(props.competition.id, () => router.reload({ only: ['competition', 'ranking', 'corrections'], preserveScroll: true }));

const rows = computed(() => props.ranking.map((r) => {
    const byCheckpoint = Object.fromEntries(r.scans.map((s) => [s.checkpoint_id, s]));

    return {
        ...r,
        cells: props.checkpoints.map((c) => ({ checkpoint: c, scan: byCheckpoint[c.id] ?? null })),
        // A closed run is only "finished" when the whole course was scanned. Closing the race, the time limit or an
        // organizer's "finish run" also set the end time, and those runners did not complete the course.
        state: r.dnf ? 'dnf' : r.finished ? (r.checkpoints >= props.checkpoints.length ? 'finished' : 'ended') : 'running',
    };
}));

const STATE = {
    running: () => ({ label: __('ON COURSE'), color: 'var(--wp-green-bright)', bg: 'color-mix(in oklab, var(--wp-green) 13%, transparent)', icon: 'radio' }),
    finished: () => ({ label: __('Finished'), color: 'var(--wp-gold)', bg: 'color-mix(in oklab, var(--wp-gold) 13%, transparent)', icon: 'flagstart' }),
    ended: () => ({ label: __('Ended'), color: 'var(--wp-muted)', bg: 'color-mix(in oklab, var(--wp-muted) 14%, transparent)', icon: 'clock' }),
    dnf: () => ({ label: __('DNF'), color: 'var(--wp-red)', bg: 'color-mix(in oklab, var(--wp-red) 13%, transparent)', icon: 'alert' }),
};

// One bottom sheet handles every correction: what to do, to whom, and the mandatory reason.
const sheet = ref(null); // { kind: 'add'|'remove'|'finish'|'disqualify'|'reinstate'|'reset_device', run, cell? }
const note = ref('');
const scannedAt = ref(''); // datetime-local value, seconds included; only used when adding a scan
const errors = ref({});
const busy = ref(false);

const pad = (n) => String(n).padStart(2, '0');
const localInput = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}`;
// The window a manual scan may fall in: from the runner's start until now.
const scanWindow = computed(() => (sheet.value?.kind === 'add' ? { min: localInput(new Date(sheet.value.run.started_at)), max: localInput(new Date()) } : null));

const open = (kind, run, cell = null) => {
    sheet.value = { kind, run, cell };
    note.value = '';
    scannedAt.value = kind === 'add' ? localInput(new Date()) : '';
    errors.value = {};
};
const close = () => (sheet.value = null);

const TITLES = {
    add: () => __('Record a checkpoint the runner reached'),
    remove: () => __('Remove this scan'),
    finish: () => __('Finish this run'),
    disqualify: () => __('Mark as DNF (did not finish)'),
    reinstate: () => __('Reinstate this runner'),
    reset_device: () => __('Reset this runner\'s phone'),
};

function submit() {
    const { kind, run, cell } = sheet.value;
    const base = url(`/administration/runs/${run.run_id}`);
    const options = {
        preserveScroll: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
        onError: (e) => (errors.value = e),
        onSuccess: close,
    };

    if (kind === 'add') router.post(`${base}/scans`, { checkpoint_id: cell.checkpoint.id, note: note.value, scanned_at: fromLocalInput(scannedAt.value) }, options);
    else if (kind === 'remove') router.delete(`${base}/scans/${cell.scan.id}`, { ...options, data: { note: note.value } });
    else if (kind === 'finish') router.post(`${base}/finish`, { note: note.value }, options);
    else if (kind === 'disqualify') router.post(`${base}/disqualify`, { reason: note.value }, options);
    else if (kind === 'reset_device') router.post(`${base}/reset-device`, { note: note.value }, options);
    else router.delete(`${base}/disqualify`, { ...options, data: { note: note.value } });
}

const ACTION = {
    add_scan: () => __('Added a scan'),
    remove_scan: () => __('Removed a scan'),
    finish: () => __('Finished the run'),
    disqualify: () => __('Marked DNF'),
    reinstate: () => __('Reinstated'),
    reset_device: () => __('Reset the phone'),
};
// Why a run that did not complete the course is closed (shown under its "ended" badge).
const ENDED_BECAUSE = {
    time_limit: () => __('Time limit reached'),
    organizer: () => __('Finished by an organizer'),
    race_closed: () => __('The race was closed'),
};
const when = (iso) => new Date(iso).toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit' });
</script>

<template>
    <AppLayout :title="__('Race control')">
        <PageHeader :title="__('Race control')" :organization="competition.organization" :back-href="url(`/administration/competitions/${competition.id}/edit`)" :back-label="competition.name">
            <template #actions>
                <Badge :label="meta.label" :color="meta.color" :bg="meta.bg" :icon="meta.icon" />
                <button v-if="live" type="button" class="wp-btn wp-btn-ghost wp-btn-compact" @click="finishRace">
                    <Icon name="flagstart" :size="16" />{{ __('Finish the competition') }}
                </button>
            </template>
        </PageHeader>

        <p class="text-sm text-muted">
            {{ __('Tap a checkpoint to add or remove a scan. Every change needs a reason and is recorded below.') }}
        </p>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <EmptyState v-if="!rows.length" icon="users">{{ __('No runners have started yet.') }}</EmptyState>
        <ul v-else class="grid gap-3 lg:grid-cols-2 lg:gap-4">
            <li v-for="r in rows" :key="r.run_id" class="wp-card p-3.5" :class="{ 'opacity-70': r.dnf }">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-field font-mono text-[13px] font-bold text-muted">{{ r.rank ?? '–' }}</span>
                        <span class="truncate font-semibold text-heading">{{ r.name }}</span>
                    </div>
                    <Badge v-bind="STATE[r.state]()" />
                </div>
                <p class="mt-2 flex items-center gap-3 font-mono text-xs text-dim">
                    <span>{{ r.score }} {{ __('pts') }}</span>
                    <span>{{ r.checkpoints }}/{{ checkpoints.length }}</span>
                    <span>{{ clock(r.time) }}</span>
                </p>
                <p v-if="r.dnf && r.dnf_reason" class="mt-1 text-xs text-danger">{{ r.dnf_reason }}</p>
                <p v-else-if="r.state === 'ended' && ENDED_BECAUSE[r.finish_reason]" class="mt-1 text-xs text-dim">{{ ENDED_BECAUSE[r.finish_reason]() }}</p>

                <div class="mt-3 flex flex-wrap gap-1.5">
                    <button
                        v-for="cell in r.cells"
                        :key="cell.checkpoint.id"
                        type="button"
                        class="flex h-9 min-w-12 items-center justify-center gap-1 rounded-[9px] px-2 text-[12px] font-semibold"
                        :class="cell.scan ? 'bg-accent text-on-accent' : 'border border-line bg-surface-2 text-dim'"
                        :aria-label="__('CP:n', { n: cell.checkpoint.order })"
                        @click="open(cell.scan ? 'remove' : 'add', r, cell)"
                    >
                        <Icon v-if="cell.scan" name="check" :size="13" :sw="3" />{{ __('CP:n', { n: cell.checkpoint.order }) }}<Icon v-if="cell.scan?.manual" name="pencil" :size="12" :title="__('Added by an organizer')" /><Icon v-if="cell.scan?.offline" name="clock" :size="12" :sw="2.4" :title="__('Scanned offline, uploaded later')" />
                    </button>
                </div>

                <div v-if="!r.finished || r.dnf || r.checkpoints >= checkpoints.length" class="mt-3 flex flex-wrap gap-4 border-t border-line pt-3 text-sm">
                    <button v-if="!r.finished && !r.dnf" type="button" class="font-semibold text-accent-strong" @click="open('finish', r)">{{ __('Finish run') }}</button>
                    <button v-if="!r.finished && !r.dnf" type="button" class="font-semibold text-accent-strong" @click="open('reset_device', r)">{{ __('Reset phone') }}</button>
                    <button v-if="!r.dnf && r.checkpoints >= checkpoints.length" type="button" class="font-semibold text-danger" @click="open('disqualify', r)">{{ __('DNF') }}</button>
                    <button v-if="r.dnf" type="button" class="font-semibold text-accent-strong" @click="open('reinstate', r)">{{ __('Reinstate') }}</button>
                </div>
            </li>
        </ul>

        <div class="flex flex-col gap-4 xl:sticky xl:top-8">
        <SectionHeader :title="__('Corrections log')" :count="corrections.length" :live="live" />
        <div class="wp-card overflow-hidden xl:max-h-[70vh] xl:overflow-y-auto">
            <ul v-if="corrections.length">
                <li v-for="c in corrections" :key="c.id" class="border-b border-line px-4 py-3 last:border-b-0">
                    <p class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="flex flex-wrap gap-x-3"><b class="text-heading">{{ ACTION[c.action]() }}</b><span>{{ c.runner }}</span><span v-if="c.checkpoint" class="text-dim">{{ c.checkpoint }}</span></span>
                        <span class="shrink-0 font-mono text-xs text-dim">{{ when(c.at) }}</span>
                    </p>
                    <p class="mt-1 text-[13px] text-muted">“{{ c.note }}” <span class="text-dim">{{ c.organizer ?? '?' }}</span></p>
                </li>
            </ul>
            <p v-else class="p-5 text-center text-sm text-muted">{{ __('No corrections yet.') }}</p>
        </div>
        </div>
        </div>

        <div v-if="sheet" class="fixed inset-0 z-50 flex items-end bg-black/60 p-4 md:items-center" @click.self="close">
            <form class="wp-card mx-auto w-full max-w-xl p-5" style="box-shadow: var(--wp-shadow)" @submit.prevent="submit">
                <h2 class="font-display text-lg font-semibold text-heading">{{ TITLES[sheet.kind]() }}</h2>
                <p class="mt-1 text-sm text-muted">
                    {{ sheet.run.name }}<span v-if="sheet.cell">, {{ __('CP:n', { n: sheet.cell.checkpoint.order }) }} {{ sheet.cell.checkpoint.name }}</span>
                </p>
                <p v-if="sheet.cell?.scan?.distance_m != null" class="mt-1 flex items-center gap-1.5 text-xs text-dim">
                    <Icon name="mappin" :size="13" />{{ __('Scanned about :n m from the checkpoint', { n: sheet.cell.scan.distance_m }) }}
                </p>

                <div v-if="sheet.kind === 'add'" class="mt-4">
                    <TextField v-model="scannedAt" :label="__('When did the runner get there?')" type="datetime-local" step="1" :min="scanWindow.min" :max="scanWindow.max" :error="errors.scanned_at" />
                    <p v-if="!errors.scanned_at" class="mt-1 text-xs text-dim">{{ __('Between the runner\'s start and now.') }}</p>
                </div>

                <p v-if="sheet.kind === 'reset_device'" class="mt-3 text-sm text-muted">
                    {{ __('Use this when the runner changed phone or browser and scans are refused. The next scan from any phone binds this run to that phone. Scans already made stay.') }}
                </p>

                <div class="mt-4">
                    <TextAreaField required v-model="note" :label="sheet.kind === 'disqualify' ? __('Reason') : __('Why are you doing this?')" :error="errors.note ?? errors.reason" />
                </div>

                <div class="mt-4 flex gap-3">
                    <button type="button" class="wp-btn wp-btn-ghost h-12 flex-1" @click="close">{{ __('Cancel') }}</button>
                    <button type="submit" class="wp-btn h-12 flex-1 disabled:opacity-60" :class="sheet.kind === 'disqualify' || sheet.kind === 'remove' ? 'bg-danger text-on-danger' : 'wp-btn-primary'" :disabled="busy">
                        {{ __('Confirm') }}
                    </button>
                </div>
            </form>
        </div>
        <ConfirmDialog :request="request" @close="request = null" />
    </AppLayout>
</template>
