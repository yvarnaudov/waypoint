<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { __, url } from '../lib/i18n';
import { statusMeta } from '../lib/status';
import Badge from './Badge.vue';
import Icon from './Icon.vue';

const props = defineProps({
    /** A CompetitionResource: id, name, date, status, checkpoints_count, competitors_count, registered */
    competition: { type: Object, required: true },
    href: { type: String, default: null },
});

const meta = computed(() => statusMeta(props.competition.status));
const date = computed(() => new Date(props.competition.date).toLocaleDateString(document.documentElement.lang, { day: 'numeric', month: 'short', year: 'numeric' }));
const cta = computed(() => {
    if (props.competition.status === 'started') return props.competition.registered ? __('Open race') : __('Live board');
    if (props.competition.status === 'active') return props.competition.registered ? __('You are in') : __('Register');
    return __('Results');
});
</script>

<template>
    <Link :href="href ?? url(`/competitions/${competition.id}`)" class="wp-card wp-card-link block p-4">
        <div class="flex items-center justify-between gap-3">
            <Badge :label="meta.label" :color="meta.color" :bg="meta.bg" :icon="meta.icon" />
            <span class="inline-flex items-center gap-1 font-mono text-xs font-medium text-dim">
                <Icon name="mappin" :size="14" />{{ __(':n CP', { n: competition.checkpoints_count ?? 0 }) }}
            </span>
        </div>
        <h3 class="mt-3.5 font-display text-[16.5px] font-semibold leading-tight text-heading">{{ competition.name }}</h3>
        <p v-if="competition.organization" class="mt-1 truncate text-[12.5px] font-medium text-muted">{{ competition.organization }}</p>
        <p class="mt-2 flex items-center gap-1.5 text-[12.5px] text-dim"><Icon name="calendar" :size="14" />{{ date }}</p>
        <div class="my-3.5 h-px bg-line" />
        <div class="flex items-center justify-between gap-3">
            <span class="flex items-center gap-1.5 text-[12.5px] text-muted">
                <Icon name="users" :size="14" /><b class="font-mono font-semibold text-body-2">{{ competition.competitors_count ?? 0 }}</b>
                {{ competition.status === 'started' ? __('on course') : __('registered') }}
            </span>
            <span class="flex items-center gap-1 text-[12.5px] font-semibold" :class="competition.registered ? 'text-accent-strong' : 'text-muted'">
                {{ cta }}<Icon name="chevron" :size="14" :sw="2.2" />
            </span>
        </div>
    </Link>
</template>
