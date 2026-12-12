<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActionMenu from '../../../components/ActionMenu.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Badge from '../../../components/Badge.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import Icon from '../../../components/Icon.vue';
import QrSheetModal from '../../../components/QrSheetModal.vue';
import PageHeader from '../../../components/PageHeader.vue';
import SearchField from '../../../components/SearchField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { __, url } from '../../../lib/i18n';
import { statusMeta } from '../../../lib/status';
import { useCurrentOrganizationName } from '../../../lib/tenancy';

const props = defineProps({
    search: { type: String, default: '' },
    status: { type: String, default: null }, // the status filter, null for all
    counts: { type: Object, default: () => ({}) }, // status -> how many match the search
    competitions: { type: Object, required: true },
});

const term = ref(props.search);
const find = (status = props.status) =>
    router.get(url('/administration/competitions'), { search: term.value || undefined, status: status || undefined }, { preserveState: true, preserveScroll: true });

// The race's life in order. Each filter wears its status's colour, filled when it is the one in use.
const FILTERS = ['inactive', 'active', 'started', 'finished'];
const total = computed(() => Object.values(props.counts).reduce((sum, n) => sum + n, 0));
const filterStyle = (status) => {
    const m = statusMeta(status);

    return props.status === status ? { color: m.color, background: m.bg, borderColor: m.border } : null;
};
const request = ref(null);
const qrFor = ref(null);
const remove = (c) => {
    request.value = {
        title: __('Delete ":name"?', { name: c.name }),
        confirmLabel: __('Delete'),
        danger: true,
        run: () => router.delete(url(`/administration/competitions/${c.id}`), { preserveScroll: true }),
    };
};

const copy = (c) => router.post(url(`/administration/competitions/${c.id}/copy`));

const statusProps = (status) => (({ label, color, bg, icon }) => ({ label, color, bg, icon }))(statusMeta(status));

const currentOrganization = useCurrentOrganizationName();
</script>

<template>
    <AppLayout :title="__('Manage competitions')">
        <PageHeader :title="__('Manage competitions')" :organization="currentOrganization">
            <template #actions>
                <Link :href="url('/administration/competitions/create')" class="wp-btn wp-btn-primary wp-btn-compact"><Icon name="plus" :size="16" /><span class="sm:hidden">{{ __('New competition').split(' ')[0] }}</span><span class="hidden sm:inline">{{ __('New competition') }}</span></Link>
            </template>
        </PageHeader>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap gap-2" role="group" :aria-label="__('Status')">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-sm font-semibold"
                    :class="status ? 'border-line text-muted hover:text-body' : 'border-line-2 bg-surface text-heading'"
                    :aria-pressed="!status"
                    @click="find(null)"
                >
                    {{ __('All') }} <span class="tabular-nums opacity-70">{{ total }}</span>
                </button>
                <button
                    v-for="s in FILTERS"
                    :key="s"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-line px-3 py-1.5 text-sm font-semibold"
                    :class="status === s ? '' : 'text-muted hover:text-body'"
                    :style="filterStyle(s)"
                    :aria-pressed="status === s"
                    @click="find(status === s ? null : s)"
                >
                    <Icon :name="statusMeta(s).icon" :size="14" :style="{ color: statusMeta(s).color }" />{{ statusMeta(s).label }}
                    <span class="tabular-nums opacity-70">{{ counts[s] ?? 0 }}</span>
                </button>
            </div>
            <SearchField v-model="term" @search="find()" />
        </div>

        <EmptyState v-if="competitions.data.length === 0" icon="flag">{{ __('No competitions here yet.') }}</EmptyState>
        <ul v-else class="grid gap-3 md:grid-cols-2 lg:gap-5 xl:grid-cols-3">
            <li v-for="c in competitions.data" :key="c.id" class="flex flex-col wp-card p-4">
                <div class="flex items-start justify-between gap-3">
                    <Link :href="url(`/administration/competitions/${c.id}/edit`)" class="font-semibold">{{ c.name }}</Link>
                    <Badge v-bind="statusProps(c.status)" />
                </div>
                <p class="mt-1 flex flex-wrap gap-x-4 text-sm text-muted">
                    <span>{{ new Date(c.date).toLocaleDateString($page.props.locale) }}</span>
                    <span>{{ __(':n checkpoints', { n: c.checkpoints_count }) }}</span>
                    <span>{{ __(':n runners', { n: c.competitors_count }) }}</span>
                </p>
                <div class="mt-auto flex items-center justify-between gap-2 pt-4">
                    <Link :href="url(`/administration/competitions/${c.id}/edit`)" class="wp-link py-2 text-sm">{{ __('Edit') }}</Link>
                    <ActionMenu>
                        <Link :href="url(`/competitions/${c.id}`)" role="menuitem" class="rounded-lg px-3 py-2 text-sm text-body hover:bg-surface-2">{{ __('View') }}</Link>
                        <button type="button" role="menuitem" class="rounded-lg px-3 py-2 text-left text-sm text-body hover:bg-surface-2" @click="qrFor = c">{{ __('QR codes') }}</button>
                        <button type="button" role="menuitem" class="rounded-lg px-3 py-2 text-left text-sm text-body hover:bg-surface-2" @click="copy(c)">{{ __('Copy') }}</button>
                        <template v-if="c.status !== 'started'">
                            <hr class="my-1 border-line" />
                            <button type="button" role="menuitem" class="rounded-lg px-3 py-2 text-left text-sm text-danger hover:bg-surface-2" @click="remove(c)">{{ __('Delete') }}</button>
                        </template>
                    </ActionMenu>
                </div>
            </li>
        </ul>

        <nav v-if="competitions.meta?.last_page > 1" class="flex justify-center gap-2 text-sm">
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
    <ConfirmDialog :request="request" @close="request = null" />
    <QrSheetModal :competition="qrFor" @close="qrFor = null" />
    </AppLayout>
</template>
