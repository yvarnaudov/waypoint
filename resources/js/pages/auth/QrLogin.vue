<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

const props = defineProps({ token: { type: String, required: true }, name: { type: String, default: null } });

const form = useForm({});
const login = () => form.post(url(`/qr-login/${props.token}`));
</script>

<template>
    <AuthLayout :title="__('Sign in with QR code')">
        <template v-if="name">
            <p class="mb-4 text-lg">{{ __('Sign in as') }} <b>{{ name }}</b>?</p>
            <p v-if="form.errors.token" class="mb-4 text-sm text-danger">{{ form.errors.token }}</p>

            <form @submit.prevent="login">
                <SubmitButton :processing="form.processing">{{ __('Sign in') }}</SubmitButton>
            </form>
        </template>
        <p v-else class="text-sm text-danger">{{ __('This QR code is invalid, expired, or has already been used.') }}</p>

        <template #footer>
            <Link :href="url('/login')" class="wp-link">{{ __('Sign in with email') }}</Link>
        </template>
    </AuthLayout>
</template>
