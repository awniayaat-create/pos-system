<script setup>
import { usePage } from '@inertiajs/vue3';
import { UiMark } from '@/ui/components';
const page = usePage();
</script>

<template>
    <div class="on-wall relative flex min-h-screen flex-col items-center justify-center overflow-hidden bg-wall px-4 py-10">
        <div class="pointer-events-none absolute -end-32 -top-32 h-96 w-96 rounded-full bg-surface-2/50" />
        <div class="pointer-events-none absolute -bottom-40 -start-40 h-[28rem] w-[28rem] rounded-full bg-surface-2/40" />
        <div class="relative w-full max-w-sm">
            <div class="mb-7 flex flex-col items-center gap-3 text-center">
                <UiMark :size="84" class="animate-pop" />
                <p class="text-2xl font-bold">{{ page.props.app?.name }}</p>
            </div>
            <div class="on-surface animate-rise rounded-[1.75rem] bg-surface p-6 text-ink shadow-pop sm:p-7"><slot /></div>
        </div>
    </div>
</template>
