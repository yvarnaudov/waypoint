<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import CompetitionCard from '../../components/CompetitionCard.vue';
import Icon from '../../components/Icon.vue';
import EmptyState from '../../components/EmptyState.vue';
import PageHeader from '../../components/PageHeader.vue';
import SearchField from '../../components/SearchField.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { __, url } from '../../lib/i18n';

const props = defineProps({
    tab: { type: String, required: true },
    search: { type: String, default: '' },
    competitions: { type: Object, required: true },
});

const tabs = [
    { key: 'live', label: 'Live', icon: 'radio' },
    { key: 'open', label: 'Open', icon: 'calendar' },
    { key: 'past', label: 'Past', icon: 'history' },
];

const term = ref(props.search);
const go = (tab) => router.get(url('/competitions'), { tab, search: term.value || undefined }, { preserveState: true });
</script>

<template>
    <AppLayout :title="__('Competitions')">
        <PageHeader :title="__('Competitions')" />

        <!-- Desktop: the tabs and the search sit on one line. -->
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="grid grid-cols-3 gap-1.5 rounded-xl border border-line bg-field p-1 lg:w-96">
            <button
                v-for="t in tabs"
                :key="t.key"
                class="flex items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-semibold"
                :class="t.key === tab ? 'bg-surface text-heading shadow-sm' : 'text-muted'"
                @click="go(t.key)"
            >
                <Icon :name="t.icon" :size="15" />{{ __(t.label) }}
            </button>
        </div>

        <SearchField v-model="term" @search="go(tab)" />

        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:gap-5 xl:grid-cols-3">
            <CompetitionCard v-for="c in competitions.data" :key="c.id" :competition="c" />
        </div>
        <EmptyState v-if="competitions.data.length === 0" icon="trophy">{{ __('No competitions here yet.') }}</EmptyState>

        <nav v-if="competitions.meta?.last_page > 1" class="flex flex-wrap justify-center gap-2 text-sm">
            <Link
                v-for="link in competitions.meta.links"
                :key="link.label"
                :href="link.url ?? '#'"
                class="rounded-lg border border-line px-3 py-1"
                :class="{ 'border-accent text-accent-strong': link.active, 'pointer-events-none opacity-40': !link.url }"
                preserve-state
                v-html="link.label"
            />
        </nav>
    </AppLayout>
</template>
