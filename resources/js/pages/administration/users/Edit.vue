<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '../../../components/PageHeader.vue';
import SelectField from '../../../components/SelectField.vue';
import SubmitButton from '../../../components/SubmitButton.vue';
import TextField from '../../../components/TextField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { __, url } from '../../../lib/i18n';
import { useCurrentOrganizationName } from '../../../lib/tenancy';

const props = defineProps({
    user: { type: Object, default: null },
    roles: { type: Array, default: () => ['competitor'] },
});

const editing = computed(() => props.user !== null);
// Someone who also belongs to other organizations: their details are the whole account's, only the role here changes.
const roleOnly = computed(() => editing.value && !props.user.account_editable);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    role: props.user?.role ?? 'competitor',
});

const roleOptions = computed(() => props.roles.map((value) => ({ value, label: __(value) })));
const save = () => {
    if (!editing.value) return form.post(url('/administration/users'));

    return form
        .transform((data) => (roleOnly.value ? { role: data.role } : data))
        .put(url(`/administration/users/${props.user.id}`));
};

const currentOrganization = useCurrentOrganizationName();
</script>

<template>
    <AppLayout :title="editing ? user.name : __('New user')" width="narrow">
        <PageHeader :title="editing ? user.name : __('New user')" :organization="currentOrganization" :back-href="url('/administration/users')" :back-label="__('Users')" />

        <form class="wp-card flex flex-col gap-4 p-4 lg:p-6" @submit.prevent="save">
            <p v-if="roleOnly" class="text-sm text-muted">
                {{ __('This person also belongs to other organizations, so only their role here can be changed. Their name and email are theirs to change.') }}
            </p>
            <TextField required v-model="form.name" :label="__('Name')" autocomplete="off" :disabled="roleOnly" :error="form.errors.name" />
            <TextField v-model="form.email" :label="__('Email (optional)')" type="email" autocomplete="off" :disabled="roleOnly" :error="form.errors.email" />
            <p v-if="!editing" class="-mt-2 text-sm text-muted">
                {{ __('With an email, the person gets a link to choose their password. Without one, they sign in with a QR login card.') }}
            </p>
            <TextField v-model="form.phone" :label="__('Phone')" type="tel" autocomplete="off" :disabled="roleOnly" :error="form.errors.phone" />
            <SelectField v-if="roles.length > 1" v-model="form.role" :label="__('Role')" :options="roleOptions" :error="form.errors.role" />
            <SubmitButton :processing="form.processing">{{ editing ? __('Save changes') : __('Create user') }}</SubmitButton>
        </form>
    </AppLayout>
</template>
