<script setup>
import UiIcon from './UiIcon.vue';
defineProps({ icon: { type: String, default: 'inbox' }, title: String, description: String });
</script>

<template>
    <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <span class="mb-4 animate-pop rounded-card bg-primary/10 p-5 text-primary"><UiIcon :name="icon" :size="28" /></span>
        <h3 class="text-lg font-bold text-ink">{{ title }}</h3>
        <p v-if="description" class="mt-1 max-w-sm text-sm text-muted">{{ description }}</p>
        <div v-if="$slots.default" class="mt-5 flex gap-2"><slot /></div>
    </div>
</template>
