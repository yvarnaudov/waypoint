<script setup>
import Icon from './Icon.vue';

// The same mark as the app icons in public/ (icon.svg and the PWA PNGs): a rounded square, the green gradient
// corner to corner, and a compass whose ring fills about 69% of it. Every size keeps those proportions.
defineProps({ size: { type: Number, default: 34 } });
</script>

<template>
    <span
        class="flex shrink-0 items-center justify-center text-on-brand"
        :style="{ width: size + 'px', height: size + 'px', borderRadius: size * 0.22 + 'px', background: 'linear-gradient(135deg, var(--wp-brand-a), var(--wp-brand-b))', boxShadow: '0 4px 14px color-mix(in oklab, var(--wp-brand-a) 28%, transparent)' }"
    >
        <Icon name="compass" :size="size * 0.75" />
    </span>
</template>
