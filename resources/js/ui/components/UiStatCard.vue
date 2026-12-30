<script setup>
import UiIcon from './UiIcon.vue';
defineProps({ label: String, value: [String, Number], hint: String, icon: String, tone: { type: String, default: 'primary' } });
const tones = { primary: 'bg-primary/10 text-primary', success: 'bg-success/10 text-success', warning: 'bg-warning/10 text-warning', danger: 'bg-danger/10 text-danger', info: 'bg-info/10 text-info' };
</script>

<template>
    <div class="rounded-card border border-line bg-surface p-4 shadow-card sm:p-5">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-muted">{{ label }}</p>
            <span v-if="icon" class="rounded-control p-2.5" :class="tones[tone]"><UiIcon :name="icon" :size="18" /></span>
        </div>
        <p class="num mt-2 text-xl font-bold sm:text-2xl text-ink">{{ value }}</p>
        <p v-if="hint" class="mt-1 text-xs text-muted">{{ hint }}</p>
    </div>
</template>
