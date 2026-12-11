<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { __ } from '../lib/i18n';
import Icon from './Icon.vue';

// The "more" menu: rarely used actions behind one icon button. Closes after a choice, on Escape and on an outside click.
defineProps({
    label: { type: String, default: null },
});

const open = ref(false);
const root = ref(null);
const menu = ref(null);
const position = ref(null); // { left, top } or { left, bottom } in viewport pixels; null until measured

// The menu is teleported to <body> and placed against the viewport, so a card or table with `overflow: hidden`
// can never clip it. It opens downward unless that would run under the phone's bottom navigation or off the
// screen; then it opens upward.
async function place() {
    await nextTick();
    const button = root.value?.getBoundingClientRect();
    const box = menu.value;
    if (!button || !box) return;

    const bottomNav = window.innerWidth < 768 ? 96 : 8;
    const up = button.bottom + box.offsetHeight + 6 > window.innerHeight - bottomNav && button.top - box.offsetHeight - 6 > 0;
    const left = Math.max(8, Math.min(button.right - box.offsetWidth, window.innerWidth - box.offsetWidth - 8));

    position.value = up ? { left: `${left}px`, bottom: `${window.innerHeight - button.top + 6}px` } : { left: `${left}px`, top: `${button.bottom + 6}px` };
}

function toggle() {
    open.value = !open.value;
    position.value = null;
    if (open.value) place();
}

const close = () => open.value && (open.value = false);
const onClick = (event) => open.value && !root.value?.contains(event.target) && !menu.value?.contains(event.target) && close();
const onKey = (event) => event.key === 'Escape' && close();

onMounted(() => {
    document.addEventListener('click', onClick);
    document.addEventListener('keydown', onKey);
    // A menu fixed to the viewport would drift away from its button, so close it when the page moves.
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onClick);
    document.removeEventListener('keydown', onKey);
    window.removeEventListener('scroll', close, true);
    window.removeEventListener('resize', close);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="wp-btn size-10 text-muted hover:bg-surface-2 hover:text-body"
            aria-haspopup="menu"
            :aria-expanded="open"
            :aria-label="label ?? __('More actions')"
            @click="toggle"
        >
            <Icon name="more" :size="18" />
        </button>
        <Teleport to="body">
            <div
                v-if="open"
                ref="menu"
                role="menu"
                class="fixed z-50 flex w-52 flex-col rounded-wp-sm border border-line-2 bg-surface p-1.5"
                :style="{ boxShadow: 'var(--wp-shadow)', visibility: position ? 'visible' : 'hidden', ...position }"
                @click="open = false"
            >
                <slot />
            </div>
        </Teleport>
    </div>
</template>
