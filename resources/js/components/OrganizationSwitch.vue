<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { __, url } from '../lib/i18n';

// Multi-tenant sites only: which organization the admin pages and new races belong to. Hidden with a single choice.
const page = usePage();
const tenancy = computed(() => page.props.tenancy);

function choose(event) {
    router.post(url(`/organizations/${event.target.value}/switch`));
}
</script>

<template>
    <label v-if="tenancy?.organizations.length > 1" class="flex min-w-0 flex-col gap-1">
        <span class="sr-only">{{ __('Organization') }}</span>
        <select
            :value="tenancy.current?.id"
            class="w-full truncate rounded-wp-sm border border-line bg-field px-2.5 py-2 text-[13px] font-semibold text-heading hover:border-line-2"
            @change="choose"
        >
            <option v-for="o in tenancy.organizations" :key="o.id" :value="o.id">{{ o.name }}</option>
        </select>
    </label>
</template>
