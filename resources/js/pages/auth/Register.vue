<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import TextField from '../../components/TextField.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import { __, url } from '../../lib/i18n';

import { ref } from 'vue';

defineProps({
    // Multi-tenant sites only: a club or school can set itself up here, its founder becoming the administrator.
    canCreateOrganization: { type: Boolean, default: false },
});

const creatingOrganization = ref(false);
const form = useForm({ name: '', email: '', phone: '', password: '', password_confirmation: '', organization_name: '' });
const submit = () => form
    .transform((data) => ({ ...data, organization_name: creatingOrganization.value ? data.organization_name : '' }))
    .post(url('/register'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <AuthLayout :title="__('Sign up')">
        <form class="flex flex-col gap-4" @submit.prevent="submit">
            <TextField required v-model="form.name" :label="__('Name')" autocomplete="name" :error="form.errors.name" />
            <TextField required v-model="form.email" :label="__('Email')" type="email" autocomplete="email" :error="form.errors.email" />
            <TextField v-model="form.phone" :label="__('Phone')" type="tel" autocomplete="tel" :error="form.errors.phone" />
            <TextField required v-model="form.password" :label="__('Password')" type="password" autocomplete="new-password" :error="form.errors.password" />
            <TextField required v-model="form.password_confirmation" :label="__('Confirm Password')" type="password" autocomplete="new-password" />
            <template v-if="canCreateOrganization">
                <label class="flex items-center gap-2 text-sm text-muted">
                    <input v-model="creatingOrganization" type="checkbox" class="size-4 accent-accent" />
                    {{ __('I am setting up an organization (a club or a school)') }}
                </label>
                <TextField
                    v-if="creatingOrganization"
                    required
                    v-model="form.organization_name"
                    :label="__('Organization name')"
                    autocomplete="organization"
                    :error="form.errors.organization_name"
                />
            </template>
            <SubmitButton :processing="form.processing">{{ __('Sign up') }}</SubmitButton>
        </form>

        <template #footer>
            <Link :href="url('/login')" class="wp-link">{{ __('Already registered?') }}</Link>
        </template>
    </AuthLayout>
</template>
