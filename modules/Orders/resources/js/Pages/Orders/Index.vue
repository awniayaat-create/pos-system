<script setup>
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiCard, UiEmptyState, UiInput, UiPageHeader, UiPagination, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ orders: Object, configs: Array, filters: Object });
const { t } = useTrans();
const { money } = useMoney();
const filters = reactive({ q: props.filters.q ?? '', config: props.filters.config ?? null, type: props.filters.type ?? null, flagged: props.filters.flagged ?? null, from: props.filters.from ?? '', to: props.filters.to ?? '' });
let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.orders.index'), filters, { preserveState: true, replace: true }), 300);
});
</script>

<template>
    <Head :title="t('Orders')" />
    <AdminLayout :title="t('Orders')">
        <UiPageHeader :title="t('Orders')" :description="t('Every sale and refund from every register.')" />
        <UiCard :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3 lg:grid-cols-6">
                <UiInput v-model="filters.q" :placeholder="t('Order number')" class="lg:col-span-2" />
                <UiSelect v-model="filters.config" :options="configs.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('All registers')" />
                <UiSelect v-model="filters.type" :options="{ sale: t('Sales'), refund: t('Refunds') }" :placeholder="t('All')" />
                <UiInput v-model="filters.from" type="date" />
                <UiInput v-model="filters.to" type="date" />
            </div>
            <UiTable
                clickable
                :rows="orders.data"
                :columns="[{ key: 'number', label: t('Order') }, { key: 'ordered_at', label: t('Date') }, { key: 'cashier', label: t('Cashier') }, { key: 'total', label: t('Total'), align: 'end' }]"
                @row-click="(row) => router.visit(route('admin.orders.show', row.id))"
            >
                <template #cell-number="{ row }">
                    <span class="num font-medium">{{ row.number }}</span>
                    <UiBadge v-if="row.is_refund" tone="danger" class="ms-2">{{ t('Refund') }}</UiBadge>
                    <UiBadge v-if="row.flagged" tone="warning" class="ms-1">{{ t('Check') }}</UiBadge>
                </template>
                <template #cell-ordered_at="{ row }"><span class="num text-muted">{{ new Date(row.ordered_at).toLocaleString() }}</span></template>
                <template #cell-total="{ row }"><span class="font-medium" :class="{ 'text-danger': row.is_refund }">{{ money(row.total) }}</span></template>
                <template #empty><UiEmptyState icon="receipt" :title="t('No orders found')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="orders.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
