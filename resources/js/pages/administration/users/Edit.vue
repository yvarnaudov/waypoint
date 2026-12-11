<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '../../../components/PageHeader.vue';
import SelectField from '../../../components/SelectField.vue';
import SubmitButton from '../../../components/SubmitButton.vue';
import TextField from '../../../components/TextField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { __, url } from '../../../lib/i18n';

const props = defineProps({
    user: { type: Object, default: null },
    roles: { type: Array, default: () => ['competitor'] },
});

const editing = computed(() => props.user !== null);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    role: props.user?.role ?? 'competitor',
});

const roleOptions = computed(() => props.roles.map((value) => ({ value, label: __(value) })));
const save = () => (editing.value ? form.put(url(`/administration/users/${props.user.id}`)) : form.post(url('/administration/users')));
</script>

<template>
    <AppLayout :title="editing ? user.name : __('New user')" width="narrow">
        <PageHeader :title="editing ? user.name : __('New user')" :back-href="url('/administration/users')" :back-label="__('Users')" />

        <form class="wp-card flex flex-col gap-4 p-4 lg:p-6" @submit.prevent="save">
            <TextField required v-model="form.name" :label="__('Name')" autocomplete="off" :error="form.errors.name" />
            <TextField v-model="form.email" :label="__('Email (optional)')" type="email" autocomplete="off" :error="form.errors.email" />
            <p v-if="!editing" class="-mt-2 text-sm text-muted">
                {{ __('With an email, the person gets a link to choose their password. Without one, they sign in with a QR login card.') }}
            </p>
            <TextField v-model="form.phone" :label="__('Phone')" type="tel" autocomplete="off" :error="form.errors.phone" />
            <SelectField v-if="roles.length > 1" v-model="form.role" :label="__('Role')" :options="roleOptions" :error="form.errors.role" />
            <SubmitButton :processing="form.processing">{{ editing ? __('Save changes') : __('Create user') }}</SubmitButton>
        </form>
    </AppLayout>
</template>
