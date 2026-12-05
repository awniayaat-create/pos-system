<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: { type: Array, default: () => [] } });
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1">
        <component
            :is="l.url ? Link : 'span'"
            v-for="(l, i) in links"
            :key="i"
            :href="l.url"
            preserve-scroll
            class="num min-w-9 rounded-control px-3 py-1.5 text-center text-sm"
            :class="l.active ? 'bg-primary text-primary-fg' : l.url ? 'text-ink hover:bg-ink/5' : 'text-muted/60'"
            v-html="l.label"
        />
    </nav>
</template>
