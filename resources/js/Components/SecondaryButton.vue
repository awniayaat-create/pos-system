<script setup>
defineProps({
    type: {
        type: String,
        default: 'button',
    },
});
</script>

<template>
    <button
        :type="type"
        class="inline-flex items-center rounded-md border border-line bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-line shadow-sm transition duration-150 ease-in-out hover:bg-line focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 disabled:opacity-25 dark:border-line dark:bg-line dark:text-line dark:hover:bg-line dark:focus:ring-offset-line"
    >
        <slot />
    </button>
</template>
