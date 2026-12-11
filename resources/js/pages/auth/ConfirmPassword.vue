<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

const form = useForm({ password: '' });
const submit = () => form.post(url('/confirm-password'), { onFinish: () => form.reset() });
</script>

<template>
    <AuthLayout :title="__('Confirm your password')">
        <p class="mb-4 text-sm text-muted">{{ __('This is a secure area of the application. Please confirm your password before continuing.') }}</p>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="current-password" :error="form.errors.password" />
            <SubmitButton :processing="form.processing">{{ __('Confirm') }}</SubmitButton>
        </form>
    </AuthLayout>
</template>
