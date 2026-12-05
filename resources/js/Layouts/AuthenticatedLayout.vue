<script setup>
// Kept for the Breeze profile pages; everything uses the design-system admin layout.
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
</script>

<template>
    <AdminLayout>
        <div v-if="$slots.header" class="mb-6"><slot name="header" /></div>
        <slot />
    </AdminLayout>
</template>
