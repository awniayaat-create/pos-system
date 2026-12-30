<script setup>
// Nuqta's mark: the letter ن as a bowl of light with its dot as the spark; the sister of Wameed's و.
defineProps({ size: { type: [Number, String], default: 32 } });
</script>

<template>
    <svg :width="size" :height="size" viewBox="0 0 100 100" aria-hidden="true" class="shrink-0">
        <path fill="currentColor" d="M85 20C96 62 80 93 49 93 21 93 5 71 13 40 19 63 31 73 49 73 69 73 79 55 85 20Z" />
        <circle cx="49" cy="37" r="13" fill="rgb(var(--color-spark))" />
    </svg>
</template>
