import { ref } from 'vue';

/**
 * Messages shown over the page, so they are visible however far it is scrolled. Rendered once by AppLayout.
 *   toast('ok' | 'err', title, message?)
 */
export const toasts = ref([]);

let nextId = 0;

export const dismissToast = (id) => {
    toasts.value = toasts.value.filter((t) => t.id !== id);
};

export const toast = (type, title, message = null) => {
    const id = ++nextId;
    // Keep the stack short: a burst of messages should not cover the screen.
    toasts.value = [...toasts.value.slice(-3), { id, type, title, message }];
    setTimeout(() => dismissToast(id), type === 'ok' ? 4000 : 8000);
};
