<script setup>
import { computed } from 'vue';
import { __ } from '../lib/i18n';
import { MEDALS } from '../lib/status';
import { clock } from '../lib/time';

const props = defineProps({
    /** BuildRanking rows: rank, user_id, name, is_me, score, checkpoints, time, started_at, finished, dnf */
    rows: { type: Array, required: true },
    total: { type: Number, required: true }, // checkpoints in the course
    showScore: { type: Boolean, default: true },
});

const items = computed(() => props.rows.map((r) => {
    const medal = r.rank !== null && r.rank <= 3 && r.checkpoints > 0 ? MEDALS[r.rank - 1] : null;
    const complete = props.total > 0 && r.checkpoints >= props.total;

    return {
        ...r,
        medal,
        complete,
        cp: r.dnf ? __('DNF') : complete ? __('FINISH') : r.checkpoints > 0 ? __('CP:n', { n: r.checkpoints }) : __('START'),
        start: new Date(r.started_at).toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit' }),
    };
}));

const chip = (r) => (r.dnf
    ? { color: 'var(--wp-red)', background: 'color-mix(in oklab, var(--wp-red) 10%, transparent)' }
    : { color: r.complete ? 'var(--wp-gold)' : 'var(--wp-green-bright)', background: r.complete ? 'color-mix(in oklab, var(--wp-gold) 10%, transparent)' : 'color-mix(in oklab, var(--wp-green) 9%, transparent)' });
const dot = (r) => (r.dnf ? 'var(--wp-red)' : r.complete ? 'var(--wp-gold)' : 'var(--wp-green)');

// Phone: a list. From md up: a table, so place, progress, score and times line up and can be scanned by eye.
// The start-time column only appears on very wide screens: a runner's name matters more than when they set off.
const COLS = 'md:grid-cols-[44px_minmax(0,1fr)_112px_84px_88px] 2xl:grid-cols-[44px_minmax(0,1fr)_112px_84px_84px_88px]';
const GRID = `md:grid ${COLS} md:items-center md:gap-4`;
</script>

<template>
    <div class="wp-card overflow-hidden">
        <div class="wp-microlabel hidden border-b border-line px-5 py-3 md:grid md:grid-cols-[44px_minmax(0,1fr)_112px_84px_88px] md:gap-4 2xl:grid-cols-[44px_minmax(0,1fr)_112px_84px_84px_88px]" aria-hidden="true">
            <span>{{ __('Rank') }}</span>
            <span>{{ __('Runner') }}</span>
            <span>{{ __('Checkpoint') }}</span>
            <span v-if="showScore">{{ __('Score') }}</span>
            <span v-else />
            <span class="hidden 2xl:block">{{ __('Start') }}</span>
            <span class="text-right">{{ __('Elapsed') }}</span>
        </div>

        <ol>
            <li
                v-for="r in items"
                :key="r.user_id"
                class="flex items-center gap-3 border-b border-line px-3.5 py-3 last:border-b-0 md:px-5"
                :class="[GRID, { 'bg-accent/5': r.is_me, 'opacity-70': r.dnf }]"
                :style="{ borderLeft: `3px solid ${r.medal ?? (r.is_me ? 'var(--wp-green-bright)' : 'transparent')}` }"
            >
                <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg font-mono text-[13px] font-bold"
                    :style="r.medal ? { background: r.medal, color: 'var(--wp-on-green)' } : { background: 'var(--wp-inset)', color: 'var(--wp-muted)' }"
                >
                    {{ r.rank ?? '–' }}
                </span>

                <div class="min-w-0 flex-1 md:flex-none">
                    <p class="flex items-center gap-2">
                        <span class="truncate text-sm font-semibold text-body">{{ r.name }}</span>
                        <span v-if="r.is_me" class="shrink-0 rounded bg-accent px-1.5 py-0.5 text-xs font-bold text-on-accent">{{ __('YOU') }}</span>
                    </p>
                    <!-- phone only: progress under the name -->
                    <p class="mt-1 flex items-center gap-2 font-mono text-xs md:hidden">
                        <span class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 font-semibold" :style="chip(r)">
                            <span class="size-1.5 rounded-full" :style="{ background: dot(r) }" />{{ r.cp }}
                        </span>
                        <span v-if="showScore" class="text-dim">{{ r.score }} {{ __('pts') }}</span>
                    </p>
                </div>

                <span class="hidden md:block">
                    <span class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 font-mono text-xs font-semibold" :style="chip(r)">
                        <span class="size-1.5 rounded-full" :style="{ background: dot(r) }" />{{ r.cp }}
                    </span>
                </span>
                <span v-if="showScore" class="hidden font-mono text-sm text-body-2 md:block">{{ r.score }} <span class="text-dim">{{ __('pts') }}</span></span>
                <span v-else class="hidden md:block" />
                <span class="hidden font-mono text-sm text-muted 2xl:block">{{ r.start }}</span>
                <span class="font-mono text-[14.5px] font-semibold text-body-2 md:text-right md:text-[15px]">{{ clock(r.time) }}</span>
            </li>
        </ol>
        <p v-if="!items.length" class="p-5 text-center text-sm text-muted">{{ __('No runners have started yet.') }}</p>
    </div>
</template>
