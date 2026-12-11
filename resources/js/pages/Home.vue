<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import BrandMark from '../components/BrandMark.vue';
import CompetitionCard from '../components/CompetitionCard.vue';
import EmptyState from '../components/EmptyState.vue';
import Icon from '../components/Icon.vue';
import LocaleSwitch from '../components/LocaleSwitch.vue';
import SectionHeader from '../components/SectionHeader.vue';
import StatCard from '../components/StatCard.vue';
import ThemeToggle from '../components/ThemeToggle.vue';
import AppLayout from '../layouts/AppLayout.vue';
import { __, url } from '../lib/i18n';
import { clock } from '../lib/time';
import '../../css/welcome.css';

const props = defineProps({
    stats: { type: Object, default: null },
    active: { type: Array, default: () => [] },
    upcoming: { type: Array, default: () => [] },
    past: { type: Array, default: () => [] },
});

// Only signed-in users receive stats; guests get the welcome screen.
const signedIn = computed(() => props.stats !== null);
const avg = computed(() => (props.stats?.avg_finish_seconds == null ? '—' : clock(props.stats.avg_finish_seconds)));
const day = (iso) => new Date(iso).toLocaleDateString(document.documentElement.lang, { day: 'numeric', month: 'short', year: 'numeric' });
</script>

<template>
    <AppLayout v-if="signedIn" :title="__('Home')">
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4 lg:gap-5">
            <StatCard icon="flag" tone="green" :value="stats.competitions" :label="__('Competitions')" />
            <StatCard icon="users" tone="blue" :value="stats.active_runners" :label="__('Runners on course')" :note="stats.active_runners ? __('live') : null" />
            <StatCard icon="circlecheck" tone="gold" :value="stats.finished_today" :label="__('Races completed today')" :note="__('of :n', { n: stats.races_today })" />
            <StatCard icon="timer" tone="purple" :value="avg" :label="__('Avg finish time')" />
        </div>

        <Link :href="url('/run')" class="wp-btn wp-btn-primary h-14 text-base lg:hidden">
            <Icon name="qr" :size="20" />{{ __('My race') }}
        </Link>

        <!-- Active and upcoming side by side; the past results get the full width underneath. -->
        <div class="grid items-start gap-6 lg:grid-cols-2 lg:gap-8">
        <div class="flex min-w-0 flex-col gap-4">
        <SectionHeader :title="__('Active')" :count="active.length" :live="active.length > 0" :href="url('/competitions?tab=live')" :action="__('View all')" />
        <div v-if="active.length" class="grid gap-3 lg:gap-5 2xl:grid-cols-2">
            <CompetitionCard v-for="c in active" :key="c.id" :competition="c" />
        </div>
        <EmptyState v-else icon="flag">{{ __('No active competitions right now.') }}</EmptyState>
        </div>

        <div class="flex min-w-0 flex-col gap-4">
        <SectionHeader :title="__('Upcoming')" :count="upcoming.length" :href="url('/competitions?tab=open')" :action="__('View all')" />
        <div v-if="upcoming.length" class="grid gap-3 lg:gap-5 2xl:grid-cols-2">
            <CompetitionCard v-for="c in upcoming" :key="c.id" :competition="c" />
        </div>
        <EmptyState v-else icon="calendar">{{ __('No upcoming competitions.') }}</EmptyState>
        </div>
        </div>

        <div class="flex min-w-0 flex-col gap-4">
        <SectionHeader :title="__('Past competitions')" :href="url('/competitions?tab=past')" :action="__('All results')" />
        <div v-if="past.length" class="wp-card overflow-hidden">
            <Link
                v-for="p in past"
                :key="p.id"
                :href="url(`/competitions/${p.id}`)"
                class="flex items-center gap-3 border-b border-line px-4 py-3.5 last:border-b-0 hover:bg-surface-2"
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-[10px] border border-line bg-surface-2 text-dim"><Icon name="trophy" :size="17" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-heading">{{ p.name }}</span>
                    <span class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-dim">
                        <span class="flex items-center gap-1 whitespace-nowrap"><Icon name="calendar" :size="13" />{{ day(p.date) }}</span>
                        <span class="flex items-center gap-1 whitespace-nowrap"><Icon name="users" :size="13" />{{ __(':n finishers', { n: p.finishers }) }}</span>
                    </span>
                </span>
                <span v-if="p.winner" class="max-w-[40%] shrink-0 text-right">
                    <span class="wp-microlabel block">{{ __('Winner') }}</span>
                    <span class="block truncate text-[13px] font-semibold text-body-2">{{ p.winner }}</span>
                </span>
            </Link>
        </div>
        <EmptyState v-else icon="trophy">{{ __('No completed competitions yet.') }}</EmptyState>
        </div>
    </AppLayout>

    <template v-else>
        <Head :title="__('Home')" />
        <main class="welcome">
            <header class="welcome-container welcome-bar">
                <span class="welcome-wordmark"><BrandMark :size="36" />Waypoint</span>
                <div class="welcome-tools"><LocaleSwitch /><ThemeToggle /></div>
            </header>
            <div class="welcome-container welcome-hero">
                <div class="welcome-head">
                    <h1 class="welcome-title">{{ __('Orienteering competitions.') }}</h1>
                    <div class="welcome-actions">
                        <Link :href="url('/login')" class="welcome-btn welcome-btn-primary">{{ __('Sign in') }}</Link>
                        <Link :href="url('/register')" class="welcome-btn welcome-btn-ghost">{{ __('Sign up') }}</Link>
                    </div>
                </div>
                <div class="welcome-stage" aria-hidden="true"><BrandMark :size="168" /></div>
            </div>
        </main>
    </template>
</template>
