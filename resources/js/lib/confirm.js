import { ref } from 'vue';

/**
 * The confirmation currently asked of the user, rendered once by AppLayout. Pages that own a dialog keep their own
 * ConfirmDialog; this is for code that has no template (signing out) and for one-line confirmations.
 *   askConfirm({ title, message?, confirmLabel?, danger?, run })
 */
export const pendingConfirm = ref(null);

export const askConfirm = (request) => {
    pendingConfirm.value = request;
};
