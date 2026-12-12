<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import AuthLayout from '../../layouts/AuthLayout.vue';
import SubmitButton from '../../components/SubmitButton.vue';
import TextField from '../../components/TextField.vue';
import { __, url } from '../../lib/i18n';
import OrganizationContact from '../../components/OrganizationContact.vue';

const props = defineProps({
    token: { type: String, required: true },
    competition: { type: Object, required: true },
    state: { type: String, required: true }, // open | closed | full
    suggestion: { type: String, required: true },
    me: { type: String, default: null }, // set when already signed in
});

const form = useForm({ name: props.suggestion });
const join = () => form.post(url(`/join/${props.token}`));
// Another random nickname from the server.
const another = () => router.reload({ only: ['suggestion'], onSuccess: () => (form.name = props.suggestion) });
</script>

<template>
    <AuthLayout :title="__('Join the race')">
        <p class="mb-1 text-sm text-muted">{{ __('You are joining') }}</p>
        <p class="font-display text-xl font-semibold text-heading" :class="competition.organization ? 'mb-1' : 'mb-5'">{{ competition.name }}</p>
        <div v-if="competition.organization" class="mb-5 flex flex-col gap-1">
            <p class="text-sm text-muted">{{ __('Organized by :name', { name: competition.organization }) }}</p>
            <OrganizationContact :contact="competition.contact" />
        </div>

        <p v-if="state === 'closed'" class="text-sm text-danger">{{ __('Registration for this competition is closed') }}</p>
        <p v-else-if="state === 'full'" class="text-sm text-danger">{{ __('This competition has no more places for guests. Ask an organizer.') }}</p>

        <form v-else class="flex flex-col gap-4" @submit.prevent="join">
            <template v-if="me">
                <p class="text-base">{{ __('Join as') }} <b>{{ me }}</b>?</p>
            </template>
            <template v-else>
                <TextField v-model="form.name" required :label="__('Your nickname')" autocomplete="off" :error="form.errors.name" />
                <button type="button" class="wp-link w-fit text-sm" @click="another">{{ __('Another nickname') }}</button>
                <p class="-mt-2 text-xs text-dim">{{ __('Use a nickname, not your real name. Everyone in the race can see it.') }}</p>
            </template>
            <p v-if="form.errors.race" class="text-sm text-danger">{{ form.errors.race }}</p>
            <SubmitButton :processing="form.processing">{{ __('Join') }}</SubmitButton>
        </form>

        <template #footer>
            <Link :href="url('/login')" class="wp-link">{{ __('Sign in with email') }}</Link>
        </template>
    </AuthLayout>
</template>
