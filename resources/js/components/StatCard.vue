<script setup>
import Icon from './Icon.vue';

defineProps({
    icon: { type: String, required: true },
    value: { type: [String, Number], required: true },
    label: { type: String, required: true },
    note: { type: String, default: null },
    tone: { type: String, default: 'green' }, // green | blue | gold | purple
});

const TONES = {
    green: ['color-mix(in oklab, var(--wp-green) 12%, transparent)', 'var(--wp-green-bright)'],
    blue: ['color-mix(in oklab, var(--wp-blue) 12%, transparent)', 'var(--wp-blue)'],
    gold: ['color-mix(in oklab, var(--wp-gold) 12%, transparent)', 'var(--wp-gold)'],
    purple: ['color-mix(in oklab, var(--wp-purple) 12%, transparent)', 'var(--wp-purple)'],
};
</script>

<template>
    <div class="wp-card p-4">
        <div class="flex items-center justify-between">
            <span class="flex size-9 items-center justify-center rounded-wp-sm" :style="{ background: TONES[tone][0], color: TONES[tone][1] }">
                <Icon :name="icon" :size="18" />
            </span>
            <span v-if="note" class="text-xs font-semibold" :style="{ color: TONES[tone][1] }">{{ note }}</span>
        </div>
        <p class="mt-3 font-display text-[28px] font-bold leading-none tracking-tight text-heading">{{ value }}</p>
        <p class="mt-1.5 text-xs font-medium text-dim">{{ label }}</p>
    </div>
</template>
