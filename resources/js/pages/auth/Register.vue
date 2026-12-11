<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '' });
const submit = () => form.post(url('/register'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AuthLayout :title="__('Sign up')">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.name" :label="__('Name')" autocomplete="name" :error="form.errors.name" />
            <TextField required v-model="form.email" :label="__('Email')" type="email" autocomplete="email" :error="form.errors.email" />
            <TextField v-model="form.phone" :label="__('Phone')" type="tel" autocomplete="tel" :error="form.errors.phone" />
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="new-password" :error="form.errors.password" />
            <TextField required v-model="form.password_confirmation" :label="__('Confirm Password')" type="password" autocomplete="new-password" />
            <SubmitButton :processing="form.processing">{{ __('Sign up') }}</SubmitButton>
        </form>

        <template #footer>
            <Link :href="url('/login')" class="wp-link">{{ __('Already registered?') }}</Link>
        </template>
    </AuthLayout>
</template>
