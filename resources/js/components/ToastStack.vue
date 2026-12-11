<script setup>
import { __ } from '../lib/i18n';
import { dismissToast, toasts } from '../lib/toast';
import Icon from './Icon.vue';
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 top-0 z-50 flex flex-col items-center gap-2 p-3 sm:items-end sm:p-5 print:hidden"
        style="padding-top: max(0.75rem, env(safe-area-inset-top))"
        aria-live="polite"
    >
        <div
            v-for="t in toasts"
            :key="t.id"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border bg-surface p-4"
            :class="t.type === 'ok' ? 'border-accent/50 text-accent-strong' : 'border-danger/50 text-danger'"
            style="box-shadow: var(--wp-shadow); animation: ori-slide 0.25s ease-out"
            :role="t.type === 'ok' ? 'status' : 'alert'"
        >
            <Icon :name="t.type === 'ok' ? 'circlecheck' : 'alert'" :size="20" :sw="2.2" class="mt-0.5 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="text-[13.5px] font-bold">{{ t.title }}</p>
                <p v-if="t.message" class="mt-0.5 text-[12.5px] text-muted">{{ t.message }}</p>
            </div>
            <button type="button" class="shrink-0 text-muted hover:text-body" :aria-label="__('Close')" @click="dismissToast(t.id)">✕</button>
        </div>
    </div>
</template>
