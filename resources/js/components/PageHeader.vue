<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';

// The top of every page: an optional way back, the title, and the page's main actions on the right of it. An action
// that cannot fit beside the title drops to the next line instead of squeezing it.
defineProps({
    title: { type: String, default: null },
    backHref: { type: String, default: null },
    backLabel: { type: String, default: null },
    // Multi-tenant sites: whose records these are, for people who work in several organizations.
    organization: { type: String, default: null },
});
</script>

<template>
    <header class="flex flex-col gap-2">
        <Link v-if="backHref" :href="backHref" class="flex w-fit items-center gap-1.5 text-sm text-dim hover:text-body">
            <Icon name="arrowleft" :size="15" />{{ backLabel }}
        </Link>
        <p v-if="organization" class="wp-microlabel -mb-1">{{ organization }}</p>
        <div v-if="title || $slots.actions" class="flex flex-wrap items-center justify-between gap-3">
            <h1 v-if="title" class="min-w-0 flex-1 basis-40 font-display text-2xl font-bold tracking-tight text-heading lg:text-3xl">{{ title }}</h1>
            <div v-if="$slots.actions" class="flex max-w-full shrink-0 flex-wrap items-center gap-3"><slot name="actions" /></div>
        </div>
    </header>
</template>
