<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '../../components/Badge.vue';
import Icon from '../../components/Icon.vue';
import SectionHeader from '../../components/SectionHeader.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import TextField from '../../components/TextField.vue';
import AppLayout from '../../layouts/AppLayout.vue';
import { askConfirm } from '../../lib/confirm';
import { __, url } from '../../lib/i18n';
import { createPasskey, passkeyErrorMessage, passkeysSupported } from '../../lib/passkeys';
import { toast } from '../../lib/toast';

const props = defineProps({
    two_factor: { type: Object, required: true },
    recovery_codes: { type: Array, default: null },
    passkeys: { type: Array, default: () => [] },
});

const base = () => url('/profile/security');

// ---- Authenticator app ----
const confirmForm = useForm({ code: '' });
const startTwoFactor = () => router.post(`${base()}/two-factor`, {}, { preserveScroll: true });
const confirmTwoFactor = () => confirmForm.post(`${base()}/two-factor/confirm`, { preserveScroll: true, onFinish: () => confirmForm.reset('code') });
const cancelEnrolling = () => router.delete(`${base()}/two-factor`, { preserveScroll: true });
const regenerate = () => router.post(`${base()}/two-factor/recovery-codes`, {}, { preserveScroll: true });
const turnOff = () =>
    askConfirm({
        title: __('Turn off two-factor authentication?'),
        message: __('Signing in will need only your password again.'),
        confirmLabel: __('Turn off'),
        danger: true,
        run: () => router.delete(`${base()}/two-factor`, { preserveScroll: true }),
    });

const copied = ref(false);
async function copyCodes() {
    await navigator.clipboard?.writeText(props.recovery_codes.join('\n'));
    copied.value = true;
}

// ---- Passkeys ----
const supported = passkeysSupported();
const newName = ref('');
const adding = ref(false);
const passkeyError = ref(null);

async function addPasskey() {
    passkeyError.value = null;
    adding.value = true;
    try {
        await createPasskey(newName.value.trim());
        newName.value = '';
        toast('ok', __('Passkey added.'));
        router.reload({ only: ['passkeys'] });
    } catch (error) {
        if (error.status === 423) {
            // The password confirmation ran out while the page was open.
            router.visit(url('/confirm-password'));
        } else {
            passkeyError.value = passkeyErrorMessage(error, __('That passkey could not be added. Try again.'));
        }
    } finally {
        adding.value = false;
    }
}

const renaming = ref(null);
const renameForm = useForm({ name: '' });
const startRename = (passkey) => {
    renaming.value = passkey.id;
    renameForm.name = passkey.name;
    renameForm.clearErrors();
};
const saveRename = (passkey) =>
    renameForm.put(`${base()}/passkeys/${passkey.id}`, { preserveScroll: true, onSuccess: () => (renaming.value = null) });
const removePasskey = (passkey) =>
    askConfirm({
        title: __('Remove this passkey?'),
        message: __('You will no longer be able to sign in with ":name".', { name: passkey.name }),
        confirmLabel: __('Remove'),
        danger: true,
        run: () => router.delete(`${base()}/passkeys/${passkey.id}`, { preserveScroll: true }),
    });

const day = (iso) => new Date(iso).toLocaleDateString(document.documentElement.lang, { day: 'numeric', month: 'short', year: 'numeric' });
</script>

<template>
    <AppLayout :title="__('Security')" width="narrow">
        <div class="flex flex-col gap-4 lg:gap-6">
            <Link :href="url('/profile')" class="wp-link flex items-center gap-1 text-sm"><Icon name="arrowleft" :size="15" />{{ __('My profile') }}</Link>

            <!-- Shown once, straight after the codes are issued. -->
            <section v-if="recovery_codes" class="wp-card flex flex-col gap-3 p-4 lg:p-6" role="alert">
                <h2 class="font-display text-[17px] font-semibold text-heading">{{ __('Your recovery codes') }}</h2>
                <p class="text-sm text-muted">{{ __('Keep these somewhere safe. Each code works once if you lose your phone, and they will not be shown again.') }}</p>
                <ul class="grid grid-cols-2 gap-2 font-mono text-sm text-heading">
                    <li v-for="code in recovery_codes" :key="code" class="rounded-lg border border-line bg-field px-3 py-2">{{ code }}</li>
                </ul>
                <button type="button" class="wp-btn wp-btn-ghost h-11" @click="copyCodes">{{ copied ? __('Copied') : __('Copy codes') }}</button>
            </section>

            <SectionHeader :title="__('Authenticator app')" />
            <section class="wp-card flex flex-col gap-4 p-4 lg:p-6">
                <template v-if="two_factor.enabled">
                    <div class="flex items-center gap-2">
                        <Badge :label="__('On')" icon="check" />
                        <span class="text-sm text-muted">{{ __(':n recovery codes left', { n: two_factor.recovery_codes_left }) }}</span>
                    </div>
                    <p class="text-sm text-muted">{{ __('Signing in with a password also asks for a code from your app.') }}</p>
                    <div class="flex flex-wrap gap-3">
                        <button type="button" class="wp-btn wp-btn-ghost h-11 px-5" @click="regenerate">{{ __('New recovery codes') }}</button>
                        <button type="button" class="wp-btn wp-btn-ghost h-11 px-5 text-danger" @click="turnOff">{{ __('Turn off') }}</button>
                    </div>
                </template>

                <template v-else-if="two_factor.enrolling">
                    <p class="text-sm text-muted">{{ __('Scan this with an authenticator app (Google Authenticator, 1Password, Authy), then enter the code it shows.') }}</p>
                    <img :src="two_factor.qr" :alt="__('QR code for your authenticator app')" class="size-48 self-center rounded-xl bg-white p-2" />
                    <p class="text-center text-sm text-muted">
                        {{ __('Or type this key in:') }}
                        <span class="mt-1 block break-all font-mono text-heading select-all">{{ two_factor.secret }}</span>
                    </p>
                    <form class="flex flex-col gap-4" @submit.prevent="confirmTwoFactor">
                        <TextField required v-model="confirmForm.code" :label="__('Authentication code')" autocomplete="one-time-code" inputmode="numeric" :error="confirmForm.errors.code" />
                        <div class="flex gap-3">
                            <SubmitButton :processing="confirmForm.processing">{{ __('Turn on') }}</SubmitButton>
                            <button type="button" class="wp-btn wp-btn-ghost h-12 px-5" @click="cancelEnrolling">{{ __('Cancel') }}</button>
                        </div>
                    </form>
                </template>

                <template v-else>
                    <p class="text-sm text-muted">{{ __('Ask for a code from an app on your phone when you sign in with your password.') }}</p>
                    <button type="button" class="wp-btn wp-btn-ghost h-11" @click="startTwoFactor"><Icon name="lock" :size="16" />{{ __('Set up') }}</button>
                </template>
            </section>

            <SectionHeader :title="__('Passkeys')" :count="passkeys.length" />
            <section class="wp-card overflow-hidden">
                <p class="p-4 text-sm text-muted lg:px-6">{{ __('Sign in with your fingerprint, face or screen lock instead of a password. A passkey needs no authentication code on top.') }}</p>

                <ul v-if="passkeys.length">
                    <li v-for="passkey in passkeys" :key="passkey.id" class="flex items-center gap-3 border-t border-line px-4 py-3.5 lg:px-6">
                        <form v-if="renaming === passkey.id" class="flex min-w-0 flex-1 items-end gap-2" @submit.prevent="saveRename(passkey)">
                            <div class="min-w-0 flex-1"><TextField required v-model="renameForm.name" :label="__('Name')" :error="renameForm.errors.name" /></div>
                            <button type="submit" class="wp-btn wp-btn-ghost h-12 px-4" :disabled="renameForm.processing">{{ __('Save') }}</button>
                        </form>
                        <template v-else>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-heading">{{ passkey.name }}</span>
                                <span class="block text-xs text-dim">
                                    {{ __('Added :date', { date: day(passkey.created_at) }) }}
                                    <template v-if="passkey.last_used_at"> · {{ __('Last used :date', { date: day(passkey.last_used_at) }) }}</template>
                                </span>
                            </span>
                            <button type="button" class="wp-btn wp-btn-ghost h-10 px-3 text-sm" @click="startRename(passkey)">{{ __('Rename') }}</button>
                            <button type="button" class="wp-btn wp-btn-ghost h-10 px-3 text-sm text-danger" @click="removePasskey(passkey)">{{ __('Remove') }}</button>
                        </template>
                    </li>
                </ul>
                <p v-else class="border-t border-line p-4 text-center text-sm text-muted lg:px-6">{{ __('No passkeys yet.') }}</p>

                <form v-if="supported" class="flex flex-col gap-3 border-t border-line p-4 lg:p-6" @submit.prevent="addPasskey">
                    <TextField v-model="newName" :label="__('Name (optional)')" autocomplete="off" />
                    <button type="submit" class="wp-btn wp-btn-ghost h-11" :disabled="adding"><Icon name="plus" :size="16" />{{ __('Add a passkey') }}</button>
                    <p v-if="passkeyError" role="alert" class="text-sm text-danger">{{ passkeyError }}</p>
                </form>
                <p v-else class="border-t border-line p-4 text-sm text-muted lg:px-6">{{ __('This browser cannot create passkeys.') }}</p>
            </section>
        </div>
    </AppLayout>
</template>
