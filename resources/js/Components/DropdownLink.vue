<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <Link
        :href="href"
        class="block w-full px-4 py-2 text-start text-sm leading-5 text-line transition duration-150 ease-in-out hover:bg-line focus:bg-line focus:outline-none dark:text-line dark:hover:bg-line dark:focus:bg-line"
    >
        <slot />
    </Link>
</template>
