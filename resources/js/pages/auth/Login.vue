<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthLayout from '../../layouts/AuthLayout.vue';
import Icon from '../../components/Icon.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';
import { passkeyErrorMessage, passkeysSupported, signInWithPasskey } from '../../lib/passkeys';

defineProps({ status: { type: String, default: null } });

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(url('/login'), { onFinish: () => form.reset('password') });

const canUsePasskey = passkeysSupported();
const passkeyError = ref(null);
const passkeyBusy = ref(false);
async function usePasskey() {
    passkeyError.value = null;
    passkeyBusy.value = true;
    try {
        const { redirect } = await signInWithPasskey(form.remember);
        router.visit(redirect);
    } catch (error) {
        passkeyError.value = passkeyErrorMessage(error, __('That passkey did not work. Try again, or sign in with your password.'));
    } finally {
        passkeyBusy.value = false;
    }
}
</script>

<template>
    <AuthLayout :title="__('Sign in')">
        <p v-if="status" class="mb-4 rounded-xl bg-accent/10 p-3 text-sm text-accent-strong">{{ status }}</p>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.email" :label="__('Email')" type="email" autocomplete="email" :error="form.errors.email" />
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="current-password" :error="form.errors.password" />
            <label class="flex items-center gap-2 text-sm text-muted">
                <input v-model="form.remember" type="checkbox" class="size-4 accent-accent" />
                {{ __('Remember me') }}
            </label>
            <SubmitButton :processing="form.processing">{{ __('Sign in') }}</SubmitButton>
        </form>

        <div v-if="canUsePasskey" class="mt-4 flex flex-col gap-2 border-t border-line pt-4">
            <button type="button" class="wp-btn wp-btn-ghost h-12 w-full" :disabled="passkeyBusy" @click="usePasskey">
                <Icon name="lock" :size="17" />{{ __('Sign in with a passkey') }}
            </button>
            <p v-if="passkeyError" role="alert" class="text-sm text-danger">{{ passkeyError }}</p>
        </div>

        <template #footer>
            <Link :href="url('/forgot-password')" class="wp-link">{{ __('Forgot your password?') }}</Link>
            <br />
            <Link :href="url('/register')" class="wp-link">{{ __('Sign up') }}</Link>
        </template>
    </AuthLayout>
</template>
