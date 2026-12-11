<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

const props = defineProps({ token: { type: String, required: true }, email: { type: String, default: '' } });

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(url('/reset-password'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AuthLayout :title="__('Reset Password')">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.email" :label="__('Email')" type="email" autocomplete="email" :error="form.errors.email" />
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="new-password" :error="form.errors.password" />
            <TextField required v-model="form.password_confirmation" :label="__('Confirm Password')" type="password" autocomplete="new-password" />
            <SubmitButton :processing="form.processing">{{ __('Reset Password') }}</SubmitButton>
        </form>
    </AuthLayout>
</template>
