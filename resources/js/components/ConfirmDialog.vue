<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { __ } from '../lib/i18n';

// A confirmation in the app's own look, replacing the browser's confirm(). The page owns the request:
//   const request = ref(null);  request.value = { title, message, confirmLabel, danger, run }
const props = defineProps({
    request: { type: Object, default: null },
});
const emit = defineEmits(['close']);

const cancelButton = ref(null);
let opener = null;

const confirm = () => {
    const run = props.request?.run;
    emit('close');
    run?.();
};
const onKey = (event) => {
    if (event.key === 'Escape') emit('close');
};

// Focus lands on Cancel, so a stray Enter never destroys anything; focus returns to what opened the dialog.
watch(
    () => props.request,
    async (request) => {
        if (request) {
            opener = document.activeElement;
            document.addEventListener('keydown', onKey);
            await nextTick();
            cancelButton.value?.focus();
        } else {
            document.removeEventListener('keydown', onKey);
            opener?.focus?.();
            opener = null;
        }
    },
);
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div v-if="request" class="fixed inset-0 z-50 flex items-end bg-black/60 p-4 md:items-center" @click.self="emit('close')">
            <div
                class="wp-card mx-auto w-full max-w-md p-5 lg:p-6"
                style="box-shadow: var(--wp-shadow)"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="confirm-title"
                aria-describedby="confirm-message"
            >
                <h2 id="confirm-title" class="font-display text-lg font-semibold text-heading">{{ request.title }}</h2>
                <p v-if="request.message" id="confirm-message" class="mt-2 text-sm text-muted">{{ request.message }}</p>

                <div class="mt-5 flex gap-3">
                    <button ref="cancelButton" type="button" class="wp-btn wp-btn-ghost h-12 flex-1" @click="emit('close')">{{ __('Cancel') }}</button>
                    <button
                        type="button"
                        class="wp-btn h-12 flex-1"
                        :class="request.danger ? 'bg-danger text-on-danger' : 'wp-btn-primary'"
                        @click="confirm"
                    >
                        {{ request.confirmLabel ?? __('Confirm') }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
