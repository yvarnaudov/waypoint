<script setup>
import Icon from './Icon.vue';

defineProps({
    label: { type: String, required: true },
    color: { type: String, default: 'var(--wp-green-bright)' },
    bg: { type: String, default: 'color-mix(in oklab, var(--wp-green) 13%, transparent)' },
    icon: { type: String, default: null },
});
</script>

<template>
    <span class="wp-chip shrink-0 whitespace-nowrap px-2.5 py-1 text-xs tracking-[.02em]" :style="{ background: bg, color }">
        <Icon v-if="icon" :name="icon" :size="13" :sw="2.2" />{{ label }}
    </span>
</template>
