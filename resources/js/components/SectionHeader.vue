<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';

defineProps({
    title: { type: String, required: true },
    count: { type: [String, Number], default: null },
    live: { type: Boolean, default: false }, // pulsing green dot before the title
    href: { type: String, default: null },
    action: { type: String, default: null },
});
</script>

<template>
    <div class="flex items-center gap-2.5">
        <span v-if="live" class="size-2 rounded-full bg-accent" style="animation: ori-pulse 1.6s ease-in-out infinite" />
        <h2 class="min-w-0 font-display text-[17px] font-semibold text-heading">{{ title }}</h2>
        <span v-if="count !== null" class="rounded-full border border-line bg-field px-2.5 py-0.5 font-mono text-xs text-faint">{{ count }}</span>
        <Link v-if="href && action" :href="href" class="ml-auto flex shrink-0 items-center gap-1 whitespace-nowrap text-[13px] font-semibold text-accent-strong">
            {{ action }}<Icon name="chevron" :size="15" />
        </Link>
    </div>
</template>
