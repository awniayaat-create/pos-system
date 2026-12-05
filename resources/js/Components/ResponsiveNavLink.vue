<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    href: {
        type: String,
        required: true,
    },
    active: {
        type: Boolean,
    },
});

const classes = computed(() =>
    props.active
        ? 'block w-full ps-3 pe-4 py-2 border-l-4 border-primary dark:border-primary text-start text-base font-medium text-primary dark:text-primary bg-primary dark:bg-primary/50 focus:outline-none focus:text-primary dark:focus:text-primary focus:bg-primary dark:focus:bg-primary focus:border-primary dark:focus:border-primary transition duration-150 ease-in-out'
        : 'block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-line dark:text-line hover:text-line dark:hover:text-line hover:bg-line dark:hover:bg-line hover:border-line dark:hover:border-line focus:outline-none focus:text-line dark:focus:text-line focus:bg-line dark:focus:bg-line focus:border-line dark:focus:border-line transition duration-150 ease-in-out',
);
</script>

<template>
    <Link :href="href" :class="classes">
        <slot />
    </Link>
</template>
