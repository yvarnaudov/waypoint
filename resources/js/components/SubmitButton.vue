<script setup>
defineProps({ processing: { type: Boolean, default: false } });
</script>

<template>
    <button
        type="submit"
        :disabled="processing"
        class="w-full rounded-xl bg-accent px-4 py-3 font-semibold text-on-button transition active:scale-[.99] disabled:opacity-60"
    >
        <slot />
    </button>
</template>
