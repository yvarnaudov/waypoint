<script setup>
import { __ } from '../lib/i18n';
import { theme, toggleTheme } from '../lib/theme';
import Icon from './Icon.vue';
</script>

<template>
    <button
        type="button"
        class="flex size-9 items-center justify-center rounded-[10px] border border-line bg-field text-muted"
        :aria-label="theme === 'light' ? __('Switch to dark theme') : __('Switch to light theme')"
        @click="toggleTheme"
    >
        <Icon :name="theme === 'light' ? 'moon' : 'sun'" :size="17" />
    </button>
</template>
