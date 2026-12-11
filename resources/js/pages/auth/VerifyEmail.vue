<script setup>
import { router, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

defineProps({ status: { type: String, default: null } });

const form = useForm({});
const resend = () => form.post(url('/email/verification-notification'));
const logout = () => router.post(url('/logout'));
</script>

<template>
    <AuthLayout :title="__('Verify your email')">
        <p class="mb-4 text-sm text-muted">
            {{ __('Before getting started, please verify your email address by clicking the link we just emailed to you. If you did not receive it, we will gladly send you another.') }}
        </p>
        <p v-if="status" class="mb-4 rounded-xl bg-accent/10 p-3 text-sm text-accent-strong">{{ status }}</p>

        <form class="flex flex-col gap-3" @submit.prevent="resend">
            <SubmitButton :processing="form.processing">{{ __('Resend Verification Email') }}</SubmitButton>
        </form>

        <template #footer>
            <button class="wp-link" @click="logout">{{ __('Sign out') }}</button>
        </template>
    </AuthLayout>
</template>
