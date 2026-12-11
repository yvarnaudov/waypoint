<script setup>
defineProps({
    label: { type: String, required: true },
    // Marks the field with * for the person filling it in. Validation stays on the server, so this is only a hint.
    required: { type: Boolean, default: false },
    options: { type: Array, required: true }, // [{ value, label }]
    error: { type: String, default: undefined },
    disabled: { type: Boolean, default: false },
});

const model = defineModel({ default: '' });
</script>

<template>
    <label class="block">
        <span class="mb-1 block text-sm text-muted">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></span>
        <select
            v-model="model"
            :aria-required="required || undefined"
            :disabled="disabled"
            class="w-full rounded-xl border border-field-edge bg-field px-3 py-3 text-base outline-none focus:border-accent disabled:opacity-50"
            :class="{ 'border-danger': error }"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
