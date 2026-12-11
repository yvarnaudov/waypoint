<script setup>
defineProps({
    label: { type: String, required: true },
    // Marks the field with * for the person filling it in. Validation stays on the server, so this is only a hint.
    required: { type: Boolean, default: false },
    error: { type: String, default: undefined },
    rows: { type: Number, default: 3 },
});

const model = defineModel({ type: String, default: '' });
</script>

<template>
    <label class="block">
        <span class="mb-1 block text-sm text-muted">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></span>
        <textarea
            v-model="model"
            :aria-required="required || undefined"
            :rows="rows"
            class="w-full rounded-xl border border-field-edge bg-field px-3 py-3 text-base outline-none focus:border-accent"
            :class="{ 'border-danger': error }"
        />
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
