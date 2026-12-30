<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import UiIcon from './UiIcon.vue';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary | secondary | ghost | danger | success | gold (the one main action of a screen)
    size: { type: String, default: 'md' },          // sm | md | lg | touch
    icon: { type: String, default: null },
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-control font-semibold transition select-none',
    'focus:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-bg',
    'disabled:cursor-not-allowed disabled:opacity-50 active:scale-[0.98]',
    {
        primary: 'bg-primary text-primary-fg hover:bg-primary/90',
        secondary: 'bg-surface text-ink border border-line hover:bg-surface-2',
        ghost: 'text-ink hover:bg-ink/5',
        danger: 'bg-danger text-white hover:bg-danger/90',
        success: 'bg-success text-white hover:bg-success/90',
        gold: 'bg-gold text-gold-fg hover:bg-gold/90',
    }[props.variant],
    {
        sm: 'h-9 px-3 text-sm',
        md: 'h-11 px-4 text-sm',
        lg: 'h-12 px-5 text-base',
        touch: 'min-h-touch px-5 text-base',
    }[props.size],
    props.block && 'w-full',
]);
</script>

<template>
    <Link v-if="href" :href="href" :class="classes"><UiIcon v-if="icon" :name="icon" /><slot /></Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading">
        <svg v-if="loading" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25" /><path d="M22 12a10 10 0 0 1-10 10" stroke="currentColor" stroke-width="3" /></svg>
        <UiIcon v-else-if="icon" :name="icon" />
        <slot />
    </button>
</template>
