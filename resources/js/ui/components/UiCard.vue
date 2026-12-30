<script setup>
defineProps({ title: String, description: String, padded: { type: Boolean, default: true } });
</script>

<template>
    <section class="min-w-0 rounded-card border border-line bg-surface shadow-card">
        <header v-if="title || $slots.actions" class="flex items-start justify-between gap-4 px-5 pt-5">
            <div>
                <h2 class="text-base font-bold text-ink">{{ title }}</h2>
                <p v-if="description" class="mt-0.5 text-sm text-muted">{{ description }}</p>
            </div>
            <div class="flex items-center gap-2"><slot name="actions" /></div>
        </header>
        <div :class="padded ? 'p-5' : title || $slots.actions ? 'pt-4' : ''"><slot /></div>
        <footer v-if="$slots.footer" class="border-t border-line bg-surface-2 px-5 py-3 rounded-b-card"><slot name="footer" /></footer>
    </section>
</template>
