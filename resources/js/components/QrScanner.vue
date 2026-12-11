<script setup>
import { ref } from 'vue';
import { QrcodeStream } from 'vue-qrcode-reader';
import '../lib/qrDecoder';
import { __ } from '../lib/i18n';

defineProps({ paused: { type: Boolean, default: false } });
const emit = defineEmits(['detect', 'close']);

const error = ref(null);

function onDetect(codes) {
    const value = codes?.[0]?.rawValue;
    if (value) emit('detect', value);
}

function onError(e) {
    error.value = {
        NotAllowedError: __('Camera access was denied. Allow the camera for this site in your browser settings.'),
        NotFoundError: __('No camera was found on this device.'),
        NotSupportedError: __('The camera needs a secure (HTTPS) connection.'),
        NotReadableError: __('The camera is in use by another app.'),
    }[e?.name] ?? __('The camera could not be started.');
}
</script>

<template>
    <!-- Phone: the camera fills the screen. Desktop: a dialog over a dimmed page. -->
    <div class="fixed inset-0 z-50 flex flex-col bg-black md:items-center md:justify-center md:bg-black/80 md:p-6">
        <div class="flex min-h-0 w-full flex-1 flex-col bg-black md:max-h-[40rem] md:max-w-xl md:flex-none md:overflow-hidden md:rounded-2xl md:border md:border-white/10">
        <header class="flex items-center justify-between p-4 text-white">
            <h2 class="font-semibold">{{ __('Scan QR code') }}</h2>
            <button class="rounded-lg border border-white/30 px-3 py-1.5 text-sm" @click="emit('close')">
                {{ __('Close') }}
            </button>
        </header>

        <div class="relative flex-1 md:h-[30rem] md:flex-none">
            <QrcodeStream v-if="!error" :paused="paused" @detect="onDetect" @error="onError" />
            <p v-else class="p-6 text-center text-danger">{{ error }}</p>
        </div>
        </div>
    </div>
</template>
