<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiPageHeader, UiPagination, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ moves: Object, filters: Object });
const { t } = useTrans();
</script>

<template>
    <Head :title="t('Stock moves')" />
    <AdminLayout :title="t('Stock moves')">
        <UiPageHeader :title="t('Stock moves')" :description="t('Every change of stock, in order. Nothing here is ever edited.')">
            <UiButton v-if="filters.product" variant="secondary" icon="x" :href="route('admin.stock.moves')">{{ t('All products') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable :rows="moves.data" :columns="[{ key: 'done_at', label: t('Date') }, { key: 'product', label: t('Product') }, { key: 'quantity', label: t('Qty'), align: 'end' }, { key: 'route', label: t('From → To') }, { key: 'reference', label: t('Reference') }, { key: 'user', label: t('User') }]">
                <template #cell-done_at="{ row }"><span class="num whitespace-nowrap text-muted">{{ new Date(row.done_at).toLocaleString() }}</span></template>
                <template #cell-quantity="{ row }"><span class="font-medium" :class="row.direction === 'in' ? 'text-success' : row.direction === 'out' ? 'text-danger' : ''">{{ row.direction === 'in' ? '+' : row.direction === 'out' ? '−' : '' }}{{ parseFloat(row.quantity) }}</span></template>
                <template #cell-route="{ row }"><span class="text-sm text-muted">{{ row.from }} → {{ row.to }}</span></template>
                <template #cell-reference="{ row }"><span class="num">{{ row.reference ?? '' }}</span> <span v-if="row.reason" class="text-xs text-muted">{{ row.reason }}</span></template>
                <template #empty><UiEmptyState icon="arrow-down-up" :title="t('No stock moves yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="moves.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
