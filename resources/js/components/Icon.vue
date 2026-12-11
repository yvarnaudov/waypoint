<script setup>
import { PATHS } from '../lib/icons';

defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 20 },
    sw: { type: [Number, String], default: 2 },
});
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        :stroke-width="sw"
        stroke-linecap="round"
        stroke-linejoin="round"
        class="block shrink-0"
        aria-hidden="true"
        v-html="PATHS[name] || ''"
    />
</template>
