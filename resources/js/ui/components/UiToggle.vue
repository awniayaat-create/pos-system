<script setup>
const model = defineModel({ type: Boolean });
defineProps({ label: String, description: String, disabled: Boolean });
</script>

<template>
    <label class="flex cursor-pointer items-center justify-between gap-4" :class="{ 'cursor-not-allowed opacity-60': disabled }">
        <span v-if="label || description">
            <span class="block text-sm font-medium text-ink">{{ label }}</span>
            <span v-if="description" class="block text-sm text-muted">{{ description }}</span>
        </span>
        <button
            type="button"
            role="switch"
            :aria-checked="model"
            :disabled="disabled"
            class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition"
            :class="model ? 'bg-primary' : 'bg-ink/20'"
            @click="model = !model"
        >
            <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="model ? 'start-[1.375rem]' : 'start-0.5'" />
        </button>
    </label>
</template>
