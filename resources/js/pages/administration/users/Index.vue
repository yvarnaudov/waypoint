<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActionMenu from '../../../components/ActionMenu.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Icon from '../../../components/Icon.vue';
import PageHeader from '../../../components/PageHeader.vue';
import SearchField from '../../../components/SearchField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { postJson } from '../../../lib/api';
import { __, url } from '../../../lib/i18n';
import { toast } from '../../../lib/toast';
import { useCurrentOrganizationName } from '../../../lib/tenancy';

const props = defineProps({
    search: { type: String, default: '' },
    users: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
});

const term = ref(props.search);
const find = () => router.get(url('/administration/users'), { search: term.value || undefined }, { preserveState: true });
const request = ref(null);
const remove = (u) => {
    request.value = {
        title: __('Delete ":name"?', { name: u.name }),
        confirmLabel: __('Delete'),
        danger: true,
        run: () => router.delete(url(`/administration/users/${u.id}`), { preserveScroll: true }),
    };
};

const removeFromOrganization = (u) => {
    request.value = {
        title: __('Remove ":name" from the organization?', { name: u.name }),
        message: __('Their account, other organizations and past results stay. They can join again with a join link.'),
        confirmLabel: __('Remove'),
        danger: true,
        run: () => router.delete(url(`/administration/users/${u.id}/membership`), { preserveScroll: true }),
    };
};

const selected = ref(new Set());
const manageable = computed(() => props.users.data.filter((u) => u.can_manage));
const toggle = (id) => {
    const next = new Set(selected.value);
    next.has(id) ? next.delete(id) : next.add(id);
    selected.value = next;
};

// One-off QR for the screen (single use, 5 minutes) or printable cards (reusable, 90 days).
const screenCode = ref(null);
const cards = ref([]);

async function showCode(user) {
    try {
        screenCode.value = { name: user.name, ...(await postJson(url(`/users/${user.id}/login-tokens`))) };
    } catch (e) {
        toast('err', e.message);
    }
}
async function printCards() {
    try {
        cards.value = (await postJson(url('/administration/login-cards'), { user_ids: [...selected.value] })).cards;
        setTimeout(() => window.print(), 300);
    } catch (e) {
        toast('err', e.data?.errors?.user_ids?.[0] ?? e.message);
    }
}

const currentOrganization = useCurrentOrganizationName();
</script>

<template>
    <AppLayout :title="__('Users')">
        <PageHeader :title="__('Users')" :organization="currentOrganization" class="print:hidden">
            <template #actions>
                <!-- On a phone only the first word shows ("New" / "Нов"); the full label returns from sm up. -->
                <Link :href="url('/administration/users/create')" class="wp-btn wp-btn-primary wp-btn-compact"><Icon name="plus" :size="16" /><span class="sm:hidden">{{ __('New user').split(' ')[0] }}</span><span class="hidden sm:inline">{{ __('New user') }}</span></Link>
            </template>
        </PageHeader>

        <SearchField v-model="term" class="print:hidden" @search="find" />


        <div v-if="selected.size" class="flex items-center justify-between rounded-xl border border-accent/40 bg-accent/10 p-3 text-sm print:hidden">
            <span>{{ __(':n selected', { n: selected.size }) }}</span>
            <button class="wp-btn wp-btn-primary wp-btn-compact" @click="printCards">{{ __('Print login cards') }}</button>
        </div>

        <!-- Phone: cards. From md up the same rows become a table. -->
        <EmptyState v-if="users.data.length === 0" icon="users" class="print:hidden">{{ __('No users found.') }}</EmptyState>
        <div v-else class="md:overflow-hidden md:rounded-wp md:border md:border-line md:bg-surface print:hidden">
            <div class="wp-microlabel hidden border-b border-line px-5 py-3 md:grid md:grid-cols-[24px_minmax(0,1.3fr)_minmax(0,1.5fr)_120px_190px] md:gap-4" aria-hidden="true">
                <span />
                <span>{{ __('Name') }}</span>
                <span>{{ __('Email') }}</span>
                <span>{{ __('Role') }}</span>
                <span class="text-right">{{ __('Actions') }}</span>
            </div>
            <ul class="flex flex-col gap-3 md:gap-0">
                <li
                    v-for="u in users.data"
                    :key="u.id"
                    class="wp-card p-4 md:grid md:grid-cols-[24px_minmax(0,1.3fr)_minmax(0,1.5fr)_120px_190px] md:items-center md:gap-4 md:rounded-none md:border-0 md:border-b md:bg-transparent md:px-5 md:py-3 md:last:border-b-0 md:hover:bg-surface-2"
                >
                    <div class="flex items-start gap-3 md:contents">
                        <input
                            v-if="u.can_manage"
                            type="checkbox"
                            class="mt-1 size-5 accent-accent md:mt-0"
                            :checked="selected.has(u.id)"
                            :aria-label="__('Select :name', { name: u.name })"
                            @change="toggle(u.id)"
                        />
                        <span v-else class="hidden md:block" />
                        <div class="min-w-0 flex-1 md:contents">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-semibold md:truncate">{{ u.name }}</span>
                                <span class="rounded-full border border-line px-2.5 py-0.5 text-xs text-muted md:hidden">{{ __(u.role) }}</span>
                            </div>
                            <p class="truncate text-sm text-muted">
                                {{ u.email ?? __('QR login only') }}<span v-if="u.phone" class="ml-3 md:hidden">{{ u.phone }}</span>
                                <span v-if="u.in_other_organizations" class="block text-xs text-dim">{{ __('Also in other organizations') }}</span>
                            </p>
                            <span class="hidden w-fit rounded-full border border-line px-2.5 py-0.5 text-xs text-muted md:block">{{ __(u.role) }}</span>
                            <div v-if="u.can_manage_membership" class="mt-2 flex items-center justify-between gap-2 md:mt-0 md:justify-end md:gap-4">
                                <Link :href="url(`/administration/users/${u.id}/edit`)" class="wp-link py-2 text-sm">{{ __('Edit') }}</Link>
                                <ActionMenu>
                                    <button v-if="u.can_manage" type="button" role="menuitem" class="rounded-lg px-3 py-2 text-left text-sm text-body hover:bg-surface-2" @click="showCode(u)">{{ __('Login QR') }}</button>
                                    <hr v-if="u.can_manage" class="my-1 border-line" />
                                    <!-- Someone in other organizations too is taken out of this one; their account is not ours to delete. -->
                                    <button
                                        v-if="u.in_other_organizations"
                                        type="button"
                                        role="menuitem"
                                        class="rounded-lg px-3 py-2 text-left text-sm text-danger hover:bg-surface-2"
                                        @click="removeFromOrganization(u)"
                                    >{{ __('Remove from organization') }}</button>
                                    <button v-else type="button" role="menuitem" class="rounded-lg px-3 py-2 text-left text-sm text-danger hover:bg-surface-2" @click="remove(u)">{{ __('Delete') }}</button>
                                </ActionMenu>
                            </div>
                            <span v-else class="hidden md:block" />
                        </div>
                    </div>
                </li>
            </ul>
        </div>

        <button v-if="manageable.length" class="wp-link self-start text-sm print:hidden" @click="selected = new Set(manageable.map((u) => u.id))">
            {{ __('Select all on this page') }}
        </button>

        <nav v-if="users.meta?.last_page > 1 || users.last_page > 1" class="flex justify-center gap-2 text-sm print:hidden">
            <Link
                v-for="link in users.links"
                :key="link.label"
                :href="link.url ?? '#'"
                class="rounded-lg border border-line px-3 py-1"
                :class="{ 'border-accent text-accent-strong': link.active, 'pointer-events-none opacity-40': !link.url }"
                preserve-state
                v-html="link.label"
            />
        </nav>

        <!-- On-screen login code: show it to the kid, they scan it with their phone. -->
        <div v-if="screenCode" class="fixed inset-0 z-40 flex items-center justify-center bg-black/70 p-4 print:hidden" @click.self="screenCode = null">
            <div class="w-full max-w-sm rounded-2xl bg-paper p-5 text-center text-paper-ink">
                <p class="text-sm text-paper-muted">{{ __('Scan to sign in as') }}</p>
                <p class="text-xl font-bold">{{ screenCode.name }}</p>
                <img :src="screenCode.qr" :alt="__('QR code')" class="mx-auto my-3 w-full" />
                <p class="text-xs text-paper-muted">{{ __('Works once and expires in 5 minutes.') }}</p>
                <button class="mt-4 w-full rounded-xl bg-paper-ink px-4 py-2 text-paper" @click="screenCode = null">{{ __('Close') }}</button>
            </div>
        </div>

        <!-- Printable cards (shown only when printing). -->
        <div v-if="cards.length" class="hidden grid-cols-2 gap-4 print:grid">
            <article v-for="card in cards" :key="card.user_id" class="break-inside-avoid rounded-xl border border-paper-muted p-4 text-center text-paper-ink">
                <p class="text-lg font-bold">{{ card.name }}</p>
                <img :src="card.qr" :alt="__('QR code')" class="mx-auto my-2 w-full max-w-52" />
                <p class="text-xs text-neutral-600">{{ __('Scan with your phone to sign in') }}</p>
            </article>
        </div>
        <ConfirmDialog :request="request" @close="request = null" />
    </AppLayout>
</template>
