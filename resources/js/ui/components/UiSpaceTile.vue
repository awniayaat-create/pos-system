<script setup>
import UiArt from './UiArt.vue';
// One space of the back office as a tile: a white drawing on its own colour.
defineProps({ label: String, art: String, hue: { type: String, default: 'blue' }, hint: String });
const hues = { blue: 'bg-hue-blue', orange: 'bg-hue-orange', green: 'bg-hue-green', violet: 'bg-hue-violet', teal: 'bg-hue-teal', rose: 'bg-hue-rose', slate: 'bg-hue-slate' };
</script>

<template>
    <span class="group flex h-full w-full flex-col items-center gap-2 rounded-card border border-line bg-surface p-2 pb-3 text-center shadow-card transition hover:-translate-y-0.5 hover:shadow-pop active:scale-[0.98]">
        <span class="flex h-20 w-full items-center justify-center rounded-control bg-gradient-to-tl from-transparent to-white/25 text-white" :class="hues[hue]">
            <UiArt :name="art" :size="40" soft="rgb(255 255 255 / .35)" class="transition group-hover:scale-110" />
        </span>
        <span class="text-sm font-semibold leading-tight text-ink">{{ label }}</span>
        <span v-if="hint" class="line-clamp-2 text-xs leading-snug text-muted">{{ hint }}</span>
    </span>
</template>
