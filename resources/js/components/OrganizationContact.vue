<script setup>
// How to reach the organization running a race: what it chose to share, as links that open mail or the phone.
defineProps({
    contact: { type: Object, default: null },
});
</script>

<template>
    <p v-if="contact" class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <a v-if="contact.email" :href="`mailto:${contact.email}`" class="wp-link">{{ contact.email }}</a>
        <a v-if="contact.phone" :href="`tel:${contact.phone.replace(/[^\d+]/g, '')}`" class="wp-link">{{ contact.phone }}</a>
    </p>
</template>
