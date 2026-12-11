<script setup>
import Icon from './Icon.vue';
import { __ } from '../lib/i18n';

defineProps({ placeholder: { type: String, default: null } });
const emit = defineEmits(['search']);
const model = defineModel({ type: String, default: '' });

// The browser's own clear (x) button empties the field and fires `search`: run the search then, so the filter is
// dropped too. Enter is handled below and prevented, so the browser does not fire `search` a second time for it.
const onNativeSearch = () => model.value === '' && emit('search');
</script>

<template>
    <label class="flex items-center gap-2.5 rounded-xl border border-field-edge bg-field px-3.5 py-2.5 text-faint focus-within:border-accent lg:w-80">
        <Icon name="search" :size="17" />
        <input
            v-model="model"
            type="search"
            :placeholder="placeholder ?? __('Search...')"
            :aria-label="placeholder ?? __('Search...')"
            class="w-full bg-transparent text-body outline-none placeholder:text-faint"
            @keydown.enter.prevent="emit('search')"
            @search="onNativeSearch"
        />
    </label>
</template>
