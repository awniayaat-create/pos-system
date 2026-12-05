<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiStatCard } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ cards: { type: Array, default: () => [] } });
const { t } = useTrans();
</script>

<template>
    <Head :title="t('Dashboard')" />
    <AdminLayout :title="t('Dashboard')">
        <div v-if="cards.length" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <UiStatCard v-for="c in cards" :key="c.key" :label="c.label" :value="c.value" :hint="c.hint" :icon="c.icon" :tone="c.tone" />
        </div>
        <UiCard v-else>
            <UiEmptyState icon="sparkles" :title="t('Welcome to Nuqta POS')" :description="t('Sales figures appear here once the first orders come in.')" />
        </UiCard>
    </AdminLayout>
</template>
