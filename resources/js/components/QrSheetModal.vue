<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { getJson } from '../lib/api';
import { __, url } from '../lib/i18n';
import { toast } from '../lib/toast';

// The printable QR cards of one competition, opened over the current page. `competition` is { id, name }, or null when closed.
const props = defineProps({
    competition: { type: Object, default: null },
});
const emit = defineEmits(['close']);

const cards = ref([]);
const loading = ref(false);
const closeButton = ref(null);

const onKey = (event) => event.key === 'Escape' && emit('close');

watch(
    () => props.competition?.id,
    async (id) => {
        cards.value = [];
        if (!id) return document.removeEventListener('keydown', onKey);

        document.addEventListener('keydown', onKey);
        loading.value = true;
        try {
            cards.value = (await getJson(url(`/administration/competitions/${id}/qr-sheet`))).cards;
            await nextTick();
            closeButton.value?.focus();
        } catch (e) {
            toast('err', __('Could not load the QR codes'), e.message);
            emit('close');
        } finally {
            loading.value = false;
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));

// Everything else on the page is hidden while printing (see app.css), so only the cards come out.
function print() {
    document.body.classList.add('printing-qr');
    window.addEventListener('afterprint', () => document.body.classList.remove('printing-qr'), { once: true });
    window.print();
}
</script>

<template>
    <Teleport to="body">
        <div v-if="competition" class="qr-modal fixed inset-0 z-50 overflow-y-auto bg-black/60 p-4 md:p-8" @click.self="emit('close')">
            <div
                class="qr-modal-panel wp-card mx-auto w-full max-w-5xl p-4 lg:p-6"
                style="box-shadow: var(--wp-shadow)"
                role="dialog"
                aria-modal="true"
                aria-labelledby="qr-title"
            >
                <div class="flex items-center justify-between gap-3 print:hidden">
                    <div class="min-w-0">
                        <h2 id="qr-title" class="font-display text-lg font-semibold text-heading">{{ __('Checkpoint QR codes') }}</h2>
                        <p class="truncate text-sm text-muted">{{ competition.name }}</p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <button type="button" class="wp-btn wp-btn-primary wp-btn-compact" :disabled="loading || !cards.length" @click="print">{{ __('Print') }}</button>
                        <button ref="closeButton" type="button" class="wp-btn wp-btn-ghost wp-btn-compact" @click="emit('close')">{{ __('Close') }}</button>
                    </div>
                </div>

                <p class="mt-3 text-sm text-muted print:hidden">
                    {{ __('Print this sheet, cut out the cards, and fix each one at its checkpoint. Runners scan the code to register.') }}
                </p>
                <p v-if="loading" class="mt-6 text-sm text-muted print:hidden">{{ __('Loading…') }}</p>

                <div class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-3 print:mt-0 print:grid-cols-2 print:gap-6">
                    <article
                        v-for="card in cards"
                        :key="card.id"
                        class="break-inside-avoid rounded-2xl border border-line bg-paper p-4 text-center text-paper-ink"
                    >
                        <p class="font-mono text-3xl font-bold">{{ __('CP:n', { n: card.order }) }}</p>
                        <img :src="card.qr" :alt="__('QR code for :name', { name: card.name })" class="mx-auto my-2 w-full max-w-60" />
                        <p class="font-semibold">{{ card.name }}</p>
                        <p class="mt-1 text-xs text-neutral-500">{{ __('Scan to register') }}</p>
                    </article>
                </div>
            </div>
        </div>
    </Teleport>
</template>
