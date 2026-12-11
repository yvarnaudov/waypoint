<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

defineProps({ status: { type: String, default: null } });

const form = useForm({ email: '' });
const submit = () => form.post(url('/forgot-password'));
</script>

<template>
    <AuthLayout :title="__('Forgot your password?')">
        <p class="mb-4 text-sm text-muted">{{ __('Enter your email and we will send you a link to choose a new password.') }}</p>
        <p v-if="status" class="mb-4 rounded-xl bg-accent/10 p-3 text-sm text-accent-strong">{{ status }}</p>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.email" :label="__('Email')" type="email" autocomplete="email" :error="form.errors.email" />
            <SubmitButton :processing="form.processing">{{ __('Email Password Reset Link') }}</SubmitButton>
        </form>

        <template #footer>
            <Link :href="url('/login')" class="wp-link">{{ __('Sign in') }}</Link>
        </template>
    </AuthLayout>
</template>
