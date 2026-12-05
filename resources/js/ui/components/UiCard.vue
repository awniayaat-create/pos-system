<script setup>
defineProps({ title: String, description: String, padded: { type: Boolean, default: true } });
</script>

<template>
    <section class="rounded-card border border-line bg-surface shadow-card">
        <header v-if="title || $slots.actions" class="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
            <div>
                <h2 class="text-base font-semibold text-ink">{{ title }}</h2>
                <p v-if="description" class="mt-0.5 text-sm text-muted">{{ description }}</p>
            </div>
            <div class="flex items-center gap-2"><slot name="actions" /></div>
        </header>
        <div :class="{ 'p-5': padded }"><slot /></div>
        <footer v-if="$slots.footer" class="border-t border-line bg-surface-2 px-5 py-3 rounded-b-card"><slot name="footer" /></footer>
    </section>
</template>
