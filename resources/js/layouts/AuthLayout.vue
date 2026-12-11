<script setup>
import { Head, Link } from '@inertiajs/vue3';
import BrandMark from '../components/BrandMark.vue';
import Icon from '../components/Icon.vue';
import LocaleSwitch from '../components/LocaleSwitch.vue';
import ThemeToggle from '../components/ThemeToggle.vue';
import { __, url } from '../lib/i18n';

defineProps({ title: { type: String, required: true } });

const points = [
    { icon: 'qr', text: 'Scan QR codes at checkpoints with your phone' },
    { icon: 'route', text: 'Follow clues from point to point' },
    { icon: 'trophy', text: 'Watch the live leaderboard' },
];
</script>

<template>
    <Head :title="title" />
    <div class="min-h-dvh lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
        <!-- Desktop: a brand panel beside the form -->
        <aside
            class="relative hidden flex-col justify-between overflow-hidden border-r border-line bg-[var(--wp-sidebar)] p-12 lg:flex"
        >
            <Link :href="url('/')" class="flex items-center gap-3">
                <BrandMark :size="44" />
                <span class="font-display text-xl font-bold tracking-tight text-heading">Waypoint</span>
            </Link>
            <div class="max-w-md">
                <h2 class="font-display text-4xl font-bold leading-tight tracking-tight text-heading">{{ __('Orienteering competitions.') }}</h2>
                <ul class="mt-8 flex flex-col gap-4">
                    <li v-for="p in points" :key="p.icon" class="flex items-center gap-3.5 text-muted">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-wp-sm border border-line bg-field text-accent-strong"><Icon :name="p.icon" :size="19" /></span>
                        {{ __(p.text) }}
                    </li>
                </ul>
            </div>
            <p class="text-sm text-faint">© Waypoint</p>
        </aside>

        <main
            class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center gap-6 px-4 py-8 lg:max-w-lg lg:bg-none lg:px-10"
        >
            <header class="flex items-center justify-between">
                <Link :href="url('/')" class="flex items-center gap-2.5 lg:invisible">
                    <BrandMark />
                    <span class="font-display text-lg font-bold tracking-tight text-heading">Waypoint</span>
                </Link>
                <div class="flex items-center gap-3">
                    <LocaleSwitch />
                    <ThemeToggle />
                </div>
            </header>

            <section class="wp-card p-5 lg:p-8" style="box-shadow: var(--wp-shadow)">
                <h1 class="mb-4 font-display text-xl font-semibold text-heading lg:text-2xl">{{ title }}</h1>
                <slot />
            </section>

            <footer class="text-center text-sm text-muted">
                <slot name="footer" />
            </footer>
        </main>
    </div>
</template>
