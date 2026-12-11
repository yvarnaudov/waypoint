<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __ } from '../../lib/i18n';

const props = defineProps({ name: { type: String, required: true }, submitUrl: { type: String, required: true } });

const form = useForm({ password: '', password_confirmation: '' });
const submit = () => form.post(props.submitUrl, { onFinish: () => form.reset() });
</script>

<template>
    <AuthLayout :title="__('Welcome, :name', { name })">
        <p class="mb-4 text-sm text-muted">{{ __('Choose a password to finish setting up your account.') }}</p>

        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="new-password" :error="form.errors.password" />
            <TextField required v-model="form.password_confirmation" :label="__('Confirm Password')" type="password" autocomplete="new-password" />
            <SubmitButton :processing="form.processing">{{ __('Set your password') }}</SubmitButton>
        </form>
    </AuthLayout>
</template>
