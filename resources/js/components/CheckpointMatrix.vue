<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { __ } from '../lib/i18n';
import { clock } from '../lib/time';
import Icon from './Icon.vue';

const props = defineProps({
    /** Course checkpoints: [{ id, name, order }] */
    checkpoints: { type: Array, required: true },
    /** BuildRanking rows (each with `started_at` and `scans: [{ checkpoint_id, scanned_at, points_awarded, manual, offline }]`) */
    rows: { type: Array, required: true },
    sequential: { type: Boolean, default: true },
});

const rows = computed(() => props.rows.map((r) => {
    const byCheckpoint = new Map(r.scans.map((s) => [s.checkpoint_id, s]));
    // In an ordered race the next unscanned checkpoint is "current"; in a free-order race there is no single next.
    const next = props.sequential && !r.finished ? props.checkpoints.find((c) => !byCheckpoint.has(c.id))?.id : null;

    return {
        ...r,
        cells: props.checkpoints.map((c) => {
            const scan = byCheckpoint.get(c.id) ?? null;

            return { checkpoint: c, scan, state: scan ? 'done' : c.id === next ? 'current' : 'pending' };
        }),
    };
}));

const timeOfDay = (iso) => new Date(iso).toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit', second: '2-digit' });
const seconds = (a, b) => Math.max(0, (new Date(b).getTime() - new Date(a).getTime()) / 1000);

/** What the popover says about one cell: when, how long into the race, the split from the previous scan, the points. */
function details(row, cell) {
    const base = { runner: row.name, code: __('CP:n', { n: cell.checkpoint.order }), name: cell.checkpoint.name, state: cell.state };
    if (!cell.scan) return base;

    const earlier = row.scans.filter((s) => s.scanned_at < cell.scan.scanned_at);
    const previous = earlier.length ? earlier[earlier.length - 1].scanned_at : null;

    return {
        ...base,
        at: timeOfDay(cell.scan.scanned_at),
        sinceStart: clock(seconds(row.started_at, cell.scan.scanned_at)),
        split: previous ? clock(seconds(previous, cell.scan.scanned_at)) : null,
        points: cell.scan.points_awarded,
        manual: cell.scan.manual,
        offline: cell.scan.offline,
    };
}

// One popover at a time, drawn at the page level: the table scrolls sideways and would clip it.
const popover = ref(null); // { info, left, top, below, key }
const panel = ref(null);
let trigger = null;

async function show(event, row, cell, key) {
    if (popover.value?.key === key) return hide();

    trigger = event.currentTarget;
    popover.value = { info: details(row, cell), key, left: 0, top: 0 };
    await nextTick();
    place();
}

function place() {
    if (!popover.value || !trigger || !panel.value) return;
    const t = trigger.getBoundingClientRect();
    const w = panel.value.offsetWidth;
    const h = panel.value.offsetHeight;
    const gap = 8;
    const below = t.bottom + gap + h <= window.innerHeight || t.top - gap - h < 0;

    popover.value = {
        ...popover.value,
        left: Math.min(Math.max(8, t.left + t.width / 2 - w / 2), window.innerWidth - w - 8),
        top: below ? t.bottom + gap : t.top - gap - h,
    };
}

function hide() {
    popover.value = null;
    trigger?.focus?.();
    trigger = null;
}

const onKey = (event) => event.key === 'Escape' && popover.value && hide();
const onOutside = (event) => {
    if (popover.value && !panel.value?.contains(event.target) && !trigger?.contains(event.target)) popover.value = null;
};
const dismiss = () => (popover.value = null);

document.addEventListener('keydown', onKey);
document.addEventListener('pointerdown', onOutside);
window.addEventListener('scroll', dismiss, true);
window.addEventListener('resize', dismiss);
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('pointerdown', onOutside);
    window.removeEventListener('scroll', dismiss, true);
    window.removeEventListener('resize', dismiss);
});
</script>

<template>
    <div class="wp-card overflow-x-auto p-3.5">
        <table class="border-separate border-spacing-y-1.5">
            <thead>
                <tr>
                    <th class="wp-microlabel sticky left-0 z-10 bg-surface pr-3 text-left">{{ __('Runner') }}</th>
                    <th v-for="c in checkpoints" :key="c.id" class="px-1 text-center text-xs font-semibold tabular-nums text-muted">{{ __('CP:n', { n: c.order }) }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in rows" :key="r.user_id">
                    <td class="sticky left-0 z-10 max-w-36 truncate bg-surface pr-3 text-[13px] font-medium" :class="r.is_me ? 'text-accent-strong' : 'text-body-2'">{{ r.name }}</td>
                    <td v-for="cell in r.cells" :key="cell.checkpoint.id" class="px-1">
                        <button
                            type="button"
                            class="mx-auto flex size-[30px] items-center justify-center rounded-[9px]"
                            :class="{
                                'bg-accent text-on-accent': cell.state === 'done',
                                'border border-amber/50 bg-amber/15': cell.state === 'current',
                                'border border-line bg-surface-2': cell.state === 'pending',
                            }"
                            :aria-label="`${r.name}, ${__('CP:n', { n: cell.checkpoint.order })}`"
                            :aria-expanded="popover?.key === `${r.user_id}:${cell.checkpoint.id}`"
                            @click="show($event, r, cell, `${r.user_id}:${cell.checkpoint.id}`)"
                        >
                            <Icon v-if="cell.state === 'done'" name="check" :size="15" :sw="3" />
                            <span v-else-if="cell.state === 'current'" class="size-2 rounded-full bg-amber" style="animation: ori-pulse 1.4s ease-in-out infinite" />
                            <span v-else class="size-[5px] rounded-full bg-line-2" />
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-if="!rows.length" class="py-3 text-center text-sm text-muted">{{ __('No runners have started yet.') }}</p>
    </div>

    <Teleport to="body">
        <div
            v-if="popover"
            ref="panel"
            role="dialog"
            :aria-label="`${popover.info.runner}, ${popover.info.code}`"
            class="fixed z-50 w-64 rounded-wp-sm border border-line-2 bg-surface p-4"
            :style="{ left: `${popover.left}px`, top: `${popover.top}px`, boxShadow: 'var(--wp-shadow)' }"
        >
            <p class="text-xs text-dim">{{ popover.info.runner }}</p>
            <p class="mt-0.5 font-semibold text-heading">
                <span class="tabular-nums">{{ popover.info.code }}</span>
                <span v-if="popover.info.name" class="ml-2">{{ popover.info.name }}</span>
            </p>

            <p v-if="popover.info.state === 'current'" class="mt-3 text-sm text-amber">{{ __('Next checkpoint') }}</p>
            <p v-else-if="popover.info.state === 'pending'" class="mt-3 text-sm text-muted">{{ __('Not scanned yet') }}</p>

            <template v-else>
                <dl class="mt-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5 text-sm">
                    <dt class="text-muted">{{ __('Scanned at') }}</dt>
                    <dd class="text-right font-medium tabular-nums text-body">{{ popover.info.at }}</dd>
                    <dt class="text-muted">{{ __('From the start') }}</dt>
                    <dd class="text-right font-medium tabular-nums text-body">{{ popover.info.sinceStart }}</dd>
                    <template v-if="popover.info.split">
                        <dt class="text-muted">{{ __('From the previous checkpoint') }}</dt>
                        <dd class="text-right font-medium tabular-nums text-body">{{ popover.info.split }}</dd>
                    </template>
                    <dt class="text-muted">{{ __('Points') }}</dt>
                    <dd class="text-right font-medium tabular-nums text-accent-strong">+{{ popover.info.points }}</dd>
                </dl>
                <p v-if="popover.info.manual" class="mt-3 flex items-center gap-1.5 text-xs text-muted"><Icon name="pencil" :size="13" />{{ __('Added by an organizer') }}</p>
                <p v-if="popover.info.offline" class="mt-1.5 flex items-center gap-1.5 text-xs text-muted"><Icon name="clock" :size="13" />{{ __('Uploaded after being offline') }}</p>
            </template>
        </div>
    </Teleport>
</template>
