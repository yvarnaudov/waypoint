<script setup>
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const switchTo = (locale) => page.url.replace(/^\/[a-z]{2}(?=\/|$|\?)/, `/${locale}`);
</script>

<template>
    <nav class="flex items-center gap-2 text-sm font-semibold text-faint" aria-label="Language">
        <Link
            v-for="locale in $page.props.locales"
            :key="locale"
            :href="switchTo(locale)"
            :class="locale === $page.props.locale ? 'text-accent-strong' : 'hover:text-muted'"
        >
            {{ locale }}
        </Link>
    </nav>
</template>
