<script setup>
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { getJson, postJson } from '../../lib/api';
import { currentPosition } from '../../lib/geo';
import { locationProblem } from '../../lib/geoMessages';
import { __, url } from '../../lib/i18n';

const props = defineProps({ token: { type: String, required: true } });

const preview = ref(null);
const result = ref(null);
const error = ref(null);
const busy = ref(false);

onMounted(async () => {
    try {
        preview.value = await getJson(url(`/scans/${props.token}`));
    } catch (e) {
        error.value = e.status === 403 ? __('You are not registered for this competition') : e.message;
    }
});

async function confirm() {
    busy.value = true;
    error.value = null;
    try {
        // A race that checks where you are needs the phone's position with the scan.
        let position = null;
        if (preview.value?.geofence_meters) {
            try {
                position = await currentPosition();
            } catch (e) {
                error.value = locationProblem(e.reason).message;

                return;
            }
        }

        result.value = await postJson(url('/scans'), { token: props.token, ...(position ?? {}) });
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AppLayout :title="__('Register checkpoint')" width="narrow">
        <section class="wp-card p-5">
            <template v-if="result">
                <p class="text-lg font-semibold text-accent-strong">✓ {{ result.message }}</p>
                <p class="mt-1 text-muted">+{{ result.points_awarded }} {{ __('pts') }}</p>
            </template>
            <template v-else-if="preview">
                <p class="text-sm text-muted">{{ preview.competition }}</p>
                <h1 class="mt-1 min-w-0 break-words text-xl font-semibold" style="overflow-wrap: break-word; min-width: 0">{{ preview.checkpoint }}</h1>
                <button class="mt-5 w-full rounded-xl bg-accent px-4 py-3 font-semibold text-on-button disabled:opacity-60" :disabled="busy" @click="confirm">
                    {{ __('Register') }}
                </button>
            </template>
            <p v-if="error" class="mt-4 text-sm text-danger">{{ error }}</p>
        </section>

        <Link :href="url('/run')" class="wp-link text-center text-sm">{{ __('Back to my race') }}</Link>
    </AppLayout>
</template>

<style scoped>
h1, h2 { overflow-wrap: break-word; min-width: 0; }
</style>
