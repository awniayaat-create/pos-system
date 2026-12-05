<script setup>
import { usePage } from '@inertiajs/vue3';
import { UiIcon } from '@/ui/components';
const page = usePage();
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-bg px-4 py-10">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center gap-3">
                <span class="flex h-12 w-12 items-center justify-center rounded-card bg-primary text-primary-fg shadow-pop"><UiIcon name="store" :size="24" /></span>
                <p class="text-lg font-semibold">{{ page.props.app?.name }}</p>
            </div>
            <div class="rounded-card border border-line bg-surface p-6 shadow-card"><slot /></div>
        </div>
    </div>
</template>
