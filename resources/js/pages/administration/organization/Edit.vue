<script setup>
import { useForm } from '@inertiajs/vue3';
import PageHeader from '../../../components/PageHeader.vue';
import SubmitButton from '../../../components/SubmitButton.vue';
import TextField from '../../../components/TextField.vue';
import AppLayout from '../../../layouts/AppLayout.vue';
import { __, url } from '../../../lib/i18n';

const props = defineProps({
    organization: { type: Object, required: true },
});

const form = useForm({
    name: props.organization.name,
    contact_email: props.organization.contact_email ?? '',
    contact_phone: props.organization.contact_phone ?? '',
});
const save = () => form.put(url('/administration/organization'));
</script>

<template>
    <AppLayout :title="__('Organization')" width="narrow">
        <PageHeader :title="__('Organization')" />

        <form class="wp-card flex flex-col gap-4 p-4 lg:p-6" @submit.prevent="save">
            <TextField required v-model="form.name" :label="__('Organization name')" autocomplete="organization" :error="form.errors.name" />
            <p class="-mt-2 text-sm text-muted">{{ __('Runners see this name on your races and on the join page.') }}</p>
            <TextField v-model="form.contact_email" :label="__('Contact email (optional)')" type="email" autocomplete="off" :error="form.errors.contact_email" />
            <TextField v-model="form.contact_phone" :label="__('Contact phone (optional)')" type="tel" autocomplete="off" :error="form.errors.contact_phone" />
            <p class="-mt-2 text-sm text-muted">{{ __('Anyone with a join link sees these, so use the organization\'s own address and number, not a personal one.') }}</p>
            <SubmitButton :processing="form.processing">{{ __('Save changes') }}</SubmitButton>
        </form>

        <p class="px-1 text-sm text-dim">
            {{ __(':members members · :competitions competitions', { members: organization.members_count, competitions: organization.competitions_count }) }}
        </p>
    </AppLayout>
</template>
