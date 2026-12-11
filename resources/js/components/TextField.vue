<script setup>
defineProps({
    label: { type: String, required: true },
    // Marks the field with * for the person filling it in. Validation stays on the server, so this is only a hint.
    required: { type: Boolean, default: false },
    type: { type: String, default: 'text' },
    error: { type: String, default: undefined },
    autocomplete: { type: String, default: undefined },
    inputmode: { type: String, default: undefined },
    disabled: { type: Boolean, default: false },
    min: { type: String, default: undefined },
    max: { type: String, default: undefined },
    step: { type: String, default: undefined },
});

const model = defineModel({ type: [String, Number], default: '' });
</script>

<template>
    <label class="block">
        <span class="mb-1 block text-sm text-muted">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></span>
        <input
            v-model="model"
            :aria-required="required || undefined"
            :type="type"
            :autocomplete="autocomplete"
            :inputmode="inputmode"
            :disabled="disabled"
            :min="min"
            :max="max"
            :step="step"
            class="w-full rounded-xl border border-field-edge bg-field px-3 py-3 text-base outline-none focus:border-accent disabled:opacity-50"
            :class="{ 'border-danger': error }"
        />
        <span v-if="error" class="mt-1 block text-sm text-danger">{{ error }}</span>
    </label>
</template>
