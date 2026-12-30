<script setup>
defineProps({ tone: { type: String, default: 'neutral' } }); // neutral | primary | success | warning | danger | info
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold"
        :class="{
            neutral: 'bg-ink/5 text-muted',
            primary: 'bg-primary/10 text-primary',
            success: 'bg-success/10 text-success',
            warning: 'bg-warning/10 text-warning',
            danger: 'bg-danger/10 text-danger',
            info: 'bg-info/10 text-info',
        }[tone]"
    ><slot /></span>
</template>
