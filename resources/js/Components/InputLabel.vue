<script setup>
defineProps({
    value: {
        type: String,
    },
});
</script>

<template>
    <label class="block text-sm font-medium text-line dark:text-line">
        <span v-if="value">{{ value }}</span>
        <span v-else><slot /></span>
    </label>
</template>
