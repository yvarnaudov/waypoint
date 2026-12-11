<script setup>
import Icon from './Icon.vue';

// What a list shows when it has nothing to list: one card, one icon, one sentence, and an optional next step.
defineProps({
    icon: { type: String, default: 'flag' },
});
</script>

<template>
    <div class="wp-card flex flex-col items-center gap-2 p-8 text-center text-muted">
        <Icon :name="icon" :size="28" class="opacity-40" />
        <span class="text-sm"><slot /></span>
        <div v-if="$slots.action" class="mt-1"><slot name="action" /></div>
    </div>
</template>
