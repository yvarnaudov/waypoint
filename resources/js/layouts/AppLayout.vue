<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import BrandMark from '../components/BrandMark.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import Icon from '../components/Icon.vue';
import LocaleSwitch from '../components/LocaleSwitch.vue';
import OrganizationSwitch from '../components/OrganizationSwitch.vue';
import ThemeToggle from '../components/ThemeToggle.vue';
import ToastStack from '../components/ToastStack.vue';
import { pendingConfirm } from '../lib/confirm';
import { __, url } from '../lib/i18n';
import { syncIdentity } from '../lib/offline';
import { toast } from '../lib/toast';

defineProps({
    title: { type: String, required: true },
    // 'wide' uses the whole content area (dashboards, tables, editors); 'narrow' keeps forms and single-purpose
    // screens at a comfortable reading width.
    width: { type: String, default: 'wide' },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
// Multi-tenant sites only: a new account belongs to no organization until a join link or an organizer brings it in.
const withoutOrganization = computed(() => page.props.tenancy && !page.props.tenancy.current);

// Server messages (a saved form, a refused action) arrive as page props after each visit; show them as toasts.
function announce(props) {
    if (props.flash?.message) toast('ok', props.flash.message);
    if (props.errors?.race) toast('err', props.errors.race);
}
// Inertia reports a response with validation errors (like a refused race action) as 'error', anything else as 'success'.
const stops = [
    router.on('success', (event) => announce(event.detail.page.props)),
    router.on('error', (event) => announce({ errors: event.detail.errors })),
];
// An error flashed by a visit that redirected here is already part of the first page when the layout mounts.
onMounted(() => {
    if (user.value) syncIdentity(user.value.id);
    announce(page.props);
});
onBeforeUnmount(() => stops.forEach((stop) => stop()));

const isOrganizer = computed(() => ['organizer', 'administrator'].includes(user.value?.role));
// Multi-tenant sites only: the organization's own settings, for its administrators.
const managesOrganization = computed(() => !!page.props.tenancy && user.value?.role === 'administrator');
const initial = computed(() => (user.value?.name ?? '?').trim().charAt(0).toUpperCase());
const starts = (path) => page.url.startsWith(url(path));

// One list of destinations drives all three navigations: the phone's bottom bar, the tablet's header links, and the
// desktop sidebar (where the organizer's tools form their own group).
const tabs = computed(() => [
    { label: __('Home'), icon: 'dashboard', href: url('/'), active: page.url === url('/') || page.url.startsWith(url('/?')), group: 'main' },
    { label: __('Competitions'), icon: 'trophy', href: url('/competitions'), active: starts('/competitions'), group: 'main' },
    { label: __('My race'), icon: 'qr', href: url('/run'), active: starts('/run') || starts('/scan'), group: 'main' },
    ...(isOrganizer.value ? [
        { label: __('Manage'), icon: 'flag', href: url('/administration/competitions'), active: starts('/administration/competitions'), group: 'organize' },
        { label: __('Users'), icon: 'users', href: url('/administration/users'), active: starts('/administration/users'), group: 'organize' },
    ] : []),
    // Not in the phone's bottom bar, which has room for five: there it is reached from the profile page.
    ...(managesOrganization.value ? [
        { label: __('Organization'), icon: 'compass', href: url('/administration/organization'), active: starts('/administration/organization'), group: 'organize', phone: false },
    ] : []),
]);
const group = (name) => tabs.value.filter((t) => t.group === name);
</script>

<template>
    <Head :title="title" />

    <div class="min-h-dvh lg:flex">
        <!-- Desktop: sidebar -->
        <aside
            class="sticky top-0 hidden h-dvh w-64 shrink-0 flex-col gap-1 overflow-y-auto border-r border-line px-4 py-5 lg:flex print:hidden"
            style="background: var(--wp-sidebar)"
        >
            <Link :href="url('/')" class="mb-5 flex items-center gap-3 px-2">
                <BrandMark :size="38" />
                <span class="font-display text-[17px] font-bold leading-none tracking-tight text-heading">Waypoint</span>
            </Link>

            <p class="wp-microlabel px-3 pb-1.5 pt-1">{{ __('Navigate') }}</p>
            <Link
                v-for="tab in group('main')"
                :key="tab.href"
                :href="tab.href"
                class="flex h-11 items-center gap-3 rounded-wp-sm px-3 text-sm"
                :class="tab.active ? 'bg-accent/10 font-semibold text-heading' : 'font-medium text-muted hover:bg-surface-2 hover:text-body'"
            >
                <Icon :name="tab.icon" :size="19" :class="tab.active ? 'text-accent-strong' : 'text-dim'" />{{ tab.label }}
            </Link>

            <template v-if="group('organize').length">
                <p class="wp-microlabel mt-4 px-3 pb-1.5 pt-1">{{ __('Organize') }}</p>
                <Link
                    v-for="tab in group('organize')"
                    :key="tab.href"
                    :href="tab.href"
                    class="flex h-11 items-center gap-3 rounded-wp-sm px-3 text-sm"
                    :class="tab.active ? 'bg-accent/10 font-semibold text-heading' : 'font-medium text-muted hover:bg-surface-2 hover:text-body'"
                >
                    <Icon :name="tab.icon" :size="19" :class="tab.active ? 'text-accent-strong' : 'text-dim'" />{{ tab.label }}
                </Link>
            </template>

            <div class="mt-auto flex flex-col gap-3 border-t border-line pt-4">
                <OrganizationSwitch />
                <div class="flex items-center justify-between px-1">
                    <LocaleSwitch />
                    <ThemeToggle />
                </div>
                <Link
                    v-if="user"
                    :href="url('/profile')"
                    class="flex items-center gap-3 rounded-wp-sm border border-line bg-field p-2.5 hover:border-line-2"
                    :class="{ 'border-accent/50': starts('/profile') }"
                >
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-[10px] font-display text-base font-bold text-on-brand" style="background: var(--wp-brand-b)">{{ initial }}</span>
                    <span class="min-w-0">
                        <span class="block truncate text-[13px] font-semibold text-heading">{{ user.name }}</span>
                        <span v-if="user.role" class="block text-xs text-faint">{{ __(user.role) }}</span>
                    </span>
                </Link>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <!-- Phone and tablet: top bar -->
            <header class="sticky top-0 z-30 border-b border-line backdrop-blur lg:hidden print:hidden" style="background: var(--wp-topbar-bg)">
                <div class="mx-auto flex h-14 w-full max-w-3xl items-center gap-3 px-4 md:max-w-none md:px-6">
                    <Link :href="url('/')" class="flex items-center gap-2.5">
                        <BrandMark :size="32" />
                        <span class="font-display text-base font-bold tracking-tight text-heading">Waypoint</span>
                    </Link>

                    <nav class="ml-4 hidden items-center gap-1 md:flex">
                        <Link
                            v-for="tab in tabs"
                            :key="tab.href"
                            :href="tab.href"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium"
                            :class="tab.active ? 'bg-accent/10 text-heading' : 'text-muted hover:text-body'"
                        >
                            {{ tab.label }}
                        </Link>
                    </nav>

                    <div class="ml-auto flex items-center gap-3">
                        <div class="max-w-44"><OrganizationSwitch /></div>
                        <LocaleSwitch />
                        <ThemeToggle />
                        <Link
                            :href="url('/profile')"
                            class="flex size-9 items-center justify-center rounded-[10px] border border-line bg-field text-muted"
                            :class="{ 'border-accent/50 text-accent-strong': starts('/profile') }"
                            :aria-label="__('My profile')"
                            :title="user?.name"
                        >
                            <Icon name="user" :size="17" />
                        </Link>
                    </div>
                </div>
            </header>

            <main
                class="mx-auto flex w-full flex-col gap-4 px-4 pb-28 pt-4 md:px-6 md:pb-10 lg:gap-6 lg:px-8 lg:pt-8 print:max-w-none print:p-0"
                :class="width === 'narrow' ? 'max-w-3xl' : 'max-w-7xl'"
            >
                <p v-if="withoutOrganization" class="wp-card p-4 text-sm text-body" role="status">
                    {{ __('You are not in any organization yet. Join a race with the link or QR code from its organizers, or ask an organizer to add you.') }}
                </p>
                <slot />
            </main>
        </div>
    </div>

    <!-- Phone: bottom tab bar -->
    <nav
        class="fixed inset-x-0 bottom-0 z-30 border-t border-line backdrop-blur md:hidden print:hidden"
        style="background: var(--wp-topbar-bg); padding-bottom: env(safe-area-inset-bottom)"
        :aria-label="__('Main')"
    >
        <ul class="mx-auto flex max-w-3xl">
            <li v-for="tab in tabs.filter((t) => t.phone !== false)" :key="tab.href" class="min-w-0 flex-1">
                <Link :href="tab.href" class="flex flex-col items-center gap-1 px-0 py-2.5 text-[11px] font-semibold tracking-tight [overflow-wrap:normal]" :class="tab.active ? 'text-accent-strong' : 'text-dim'">
                    <span class="flex h-7 w-12 items-center justify-center rounded-full" :style="tab.active ? { background: 'color-mix(in oklab, var(--wp-green) 12%, transparent)' } : {}">
                        <Icon :name="tab.icon" :size="20" />
                    </span>
                    <span class="block w-full text-center leading-tight [overflow-wrap:normal]">{{ tab.label }}</span>
                </Link>
            </li>
        </ul>
    </nav>

    <ToastStack />
    <ConfirmDialog :request="pendingConfirm" @close="pendingConfirm = null" />
</template>
