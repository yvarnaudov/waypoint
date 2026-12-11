<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthLayout from '../../layouts/AuthLayout.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import TextField from '../../components/TextField.vue';
import { __, url } from '../../lib/i18n';

const form = useForm({ code: '', recovery_code: '' });
const useRecovery = ref(false);

// Only one of the two fields is sent: the server reads whichever is filled.
const toggle = () => {
    useRecovery.value = !useRecovery.value;
    form.reset();
    form.clearErrors();
};
const submit = () => form.post(url('/two-factor-challenge'), { onFinish: () => form.reset('code', 'recovery_code') });
</script>

<template>
    <AuthLayout :title="__('Two-factor authentication')">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <template v-if="!useRecovery">
                <p class="text-sm text-muted">{{ __('Enter the 6-digit code from your authenticator app.') }}</p>
                <TextField
                    required
                    v-model="form.code"
                    :label="__('Authentication code')"
                    autocomplete="one-time-code"
                    inputmode="numeric"
                    :error="form.errors.code"
                />
            </template>
            <template v-else>
                <p class="text-sm text-muted">{{ __('Enter one of your recovery codes. Each works only once.') }}</p>
                <TextField
                    required
                    v-model="form.recovery_code"
                    :label="__('Recovery code')"
                    autocomplete="off"
                    :error="form.errors.recovery_code"
                />
            </template>
            <SubmitButton :processing="form.processing">{{ __('Sign in') }}</SubmitButton>
        </form>

        <template #footer>
            <button type="button" class="wp-link" @click="toggle">
                {{ useRecovery ? __('Use an authentication code') : __('Use a recovery code') }}
            </button>
            <br />
            <Link :href="url('/login')" class="wp-link">{{ __('Back to sign in') }}</Link>
        </template>
    </AuthLayout>
</template>
