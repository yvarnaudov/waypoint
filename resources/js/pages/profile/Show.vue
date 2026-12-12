<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '../../components/Badge.vue';
import Icon from '../../components/Icon.vue';
import SectionHeader from '../../components/SectionHeader.vue';
import StatCard from '../../components/StatCard.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import TextField from '../../components/TextField.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { __, url } from '../../lib/i18n';
import { signOut } from '../../lib/session';
import { MEDALS, statusMeta } from '../../lib/status';
import { clock } from '../../lib/time';

const props = defineProps({
    profile: { type: Object, required: true },
    stats: { type: Object, required: true },
    upcoming: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    // Multi-tenant sites only: every organization the person belongs to, with their role there.
    organizations: { type: Array, default: null },
});

const page = usePage();
const editing = ref(false);
const form = useForm({ name: props.profile.name, email: props.profile.email ?? '', phone: props.profile.phone ?? '', current_password: '' });
// Moving the account to a new address asks for the current password; changing only the name does not.
const emailChanged = computed(() => form.email.trim().toLowerCase() !== (props.profile.email ?? ''));
const edit = () => {
    form.defaults({ name: props.profile.name, email: props.profile.email ?? '', phone: props.profile.phone ?? '', current_password: '' }).reset();
    form.clearErrors();
    editing.value = true;
};
const save = () => form.put(url('/profile'), { preserveScroll: true, onSuccess: () => (editing.value = false), onFinish: () => form.reset('current_password') });
const initial = computed(() => props.profile.name.trim().charAt(0).toUpperCase());
const day = (iso) => new Date(iso).toLocaleDateString(document.documentElement.lang, { day: 'numeric', month: 'short', year: 'numeric' });
const medal = (h) => (h.finished_race && h.rank !== null && h.rank <= 3 ? MEDALS[h.rank - 1] : null);
</script>

<template>
    <AppLayout :title="__('My profile')">
        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:gap-8">
        <!-- Left on a desktop: who I am, in numbers. -->
        <div class="flex flex-col gap-4 lg:sticky lg:top-8 lg:gap-6">
        <section class="wp-card flex items-center gap-4 p-4 lg:p-6">
            <span class="flex size-14 shrink-0 items-center justify-center rounded-2xl font-display text-2xl font-bold text-on-brand" style="background: var(--wp-brand-b)">
                {{ initial }}
            </span>
            <div class="min-w-0 flex-1">
                <h1 class="truncate font-display text-xl font-bold text-heading">{{ profile.name }}</h1>
                <p class="truncate text-sm text-muted">{{ profile.email ?? __('QR login only') }}<span v-if="profile.phone" class="ml-3">{{ profile.phone }}</span></p>
                <span v-if="profile.role" class="wp-chip mt-1.5 border border-line px-2.5 py-0.5 text-xs text-muted">{{ __(profile.role) }}</span>
            </div>
        </section>

        <section v-if="organizations?.length" class="wp-card p-4 lg:p-6">
            <h2 class="wp-microlabel mb-3">{{ __('My organizations') }}</h2>
            <ul class="flex flex-col gap-2.5">
                <li v-for="o in organizations" :key="o.id" class="flex items-center justify-between gap-3">
                    <span class="min-w-0 truncate text-sm font-semibold text-heading">{{ o.name }}</span>
                    <span class="flex shrink-0 items-center gap-2">
                        <Link
                            v-if="o.role === 'administrator' && o.id === $page.props.tenancy?.current?.id"
                            :href="url('/administration/organization')"
                            class="wp-link text-xs"
                        >{{ __('Settings') }}</Link>
                        <span class="wp-chip border border-line px-2.5 py-0.5 text-xs text-muted">{{ __(o.role) }}</span>
                    </span>
                </li>
            </ul>
        </section>

        <section class="wp-card p-4 lg:p-6">
            <div v-if="!editing" class="flex flex-col gap-3">
                <button type="button" class="wp-btn wp-btn-ghost h-11 w-full" @click="edit">
                    <Icon name="pencil" :size="16" />{{ __('Edit profile') }}
                </button>
                <!-- Two-factor and passkeys need a password to confirm with, which QR-only accounts do not have. -->
                <Link v-if="profile.email" :href="url('/profile/security')" class="wp-btn wp-btn-ghost h-11 w-full">
                    <Icon name="lock" :size="16" />{{ __('Security') }}
                </Link>
            </div>
            <form v-else class="flex flex-col gap-4" @submit.prevent="save">
                <TextField required v-model="form.name" :label="__('Name')" autocomplete="name" :error="form.errors.name" />
                <TextField :required="!!profile.email" v-model="form.email" :label="profile.email ? __('Email') : __('Email (optional)')" type="email" autocomplete="email" :error="form.errors.email" />
                <TextField v-model="form.phone" :label="__('Phone')" type="tel" autocomplete="tel" :error="form.errors.phone" />
                <template v-if="emailChanged">
                    <p class="-mt-2 text-sm text-muted">{{ __('We will send a link to the new address. Until you confirm it, you cannot use the app.') }}</p>
                    <TextField required v-model="form.current_password" :label="__('Current password')" type="password" autocomplete="current-password" :error="form.errors.current_password" />
                </template>
                <div class="flex gap-3">
                    <SubmitButton :processing="form.processing">{{ __('Save changes') }}</SubmitButton>
                    <button type="button" class="wp-btn wp-btn-ghost h-12 px-5" @click="editing = false">{{ __('Cancel') }}</button>
                </div>
            </form>
        </section>

        <div class="grid grid-cols-3 gap-3">
            <StatCard icon="flag" tone="green" :value="stats.races" :label="__('Races')" />
            <StatCard icon="trophy" tone="gold" :value="stats.podiums" :label="__('Podiums')" />
            <StatCard icon="trendup" tone="purple" :value="stats.best_rank ? `#${stats.best_rank}` : '—'" :label="__('Best place')" />
        </div>

        <button type="button" class="wp-btn wp-btn-ghost hidden h-12 lg:flex" @click="signOut(page.props.auth.user.id)">
            <Icon name="lock" :size="17" />{{ __('Sign out') }}
        </button>
        </div>

        <!-- Right on a desktop: what is coming and what I have done. -->
        <div class="flex min-w-0 flex-col gap-4 lg:gap-6">
        <template v-if="upcoming.length">
            <SectionHeader :title="__('Coming up')" :count="upcoming.length" />
            <div class="wp-card overflow-hidden">
                <Link
                    v-for="c in upcoming"
                    :key="c.id"
                    :href="url(`/competitions/${c.id}`)"
                    class="flex items-center justify-between gap-3 border-b border-line px-4 py-3.5 last:border-b-0 hover:bg-surface-2"
                >
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold text-heading">{{ c.name }}</span>
                        <span class="mt-0.5 flex items-center gap-1.5 text-xs text-dim"><Icon name="calendar" :size="13" />{{ day(c.date) }}<span class="ml-2">{{ __(':n checkpoints', { n: c.checkpoints }) }}</span></span>
                    </span>
                    <Badge v-bind="(({ label, color, bg, icon }) => ({ label, color, bg, icon }))(statusMeta(c.status))" />
                </Link>
            </div>
        </template>

        <SectionHeader :title="__('My races')" :count="history.length" />
        <div v-if="history.length" class="wp-card overflow-hidden">
            <Link
                v-for="h in history"
                :key="h.competition.id"
                :href="url(`/competitions/${h.competition.id}`)"
                class="flex items-center gap-3 border-b border-line px-4 py-3.5 last:border-b-0 hover:bg-surface-2"
            >
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-lg font-mono text-sm font-bold"
                    :style="medal(h) ? { background: medal(h), color: 'var(--wp-on-green)' } : { background: 'var(--wp-inset)', color: 'var(--wp-muted)' }"
                >
                    {{ h.dnf ? '–' : (h.rank ?? '–') }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2">
                        <span class="truncate text-sm font-semibold text-heading">{{ h.competition.name }}</span>
                        <span v-if="h.live" class="size-1.5 shrink-0 rounded-full bg-accent" style="animation: ori-pulse 1.6s ease-in-out infinite" :title="__('In Progress')" />
                    </span>
                    <span class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-dim"><span>{{ day(h.competition.date) }}</span><span>{{ h.checkpoints_done }}/{{ h.checkpoints_total }} {{ __('CP') }}</span><span>{{ h.score }} {{ __('pts') }}</span></span>
                </span>
                <span class="shrink-0 text-right">
                    <span v-if="h.dnf" class="text-sm font-bold text-danger">{{ __('DNF') }}</span>
                    <span v-else class="font-mono text-sm font-semibold text-body-2">{{ clock(h.time) }}</span>
                </span>
            </Link>
        </div>
        <div v-else class="wp-card p-8 text-center text-sm text-muted">{{ __('You have not run any races yet.') }}</div>

        <button type="button" class="wp-btn wp-btn-ghost h-12 lg:hidden" @click="signOut(page.props.auth.user.id)">
            <Icon name="lock" :size="17" />{{ __('Sign out') }}
        </button>
        </div>
        </div>
    </AppLayout>
</template>
