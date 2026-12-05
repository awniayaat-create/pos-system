<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

/** Lots that expired or will soon: sell them first, or write them off. */
const props = defineProps({ days: Number, lots: Array });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const expired = computed(() => props.lots.filter((l) => l.expired));
const atRisk = computed(() => props.lots.reduce((s, l) => s + l.value, 0));
function scrap(lot) {
    if (confirm(t('Throw away :quantity of :product?', { quantity: lot.quantity, product: lot.product }))) router.post(route('admin.stock.lots.scrap', lot.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Expiring soon')" />
    <AdminLayout :title="t('Expiring soon')">
        <UiPageHeader :title="t('Expiring soon')" :description="t('Lots on the shelves that expire within :days days. Sales take the lot that expires first.', { days })">
            <div class="inline-flex rounded-control border border-line bg-surface p-1">
                <button v-for="d in [7, 30, 90]" :key="d" type="button" class="num rounded-control px-3 py-1.5 text-sm font-medium" :class="days === d ? 'bg-primary text-primary-fg' : 'text-muted hover:text-ink'" @click="router.get(route('admin.stock.expiry'), { days: d }, { preserveState: true })">{{ t(':count days', { count: d }) }}</button>
            </div>
        </UiPageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Already expired')" :value="String(expired.length)" icon="calendar-x" :tone="expired.length ? 'danger' : 'success'" />
            <UiStatCard :label="t('Lots to sell first')" :value="String(lots.length - expired.length)" icon="hourglass" tone="warning" />
            <UiStatCard :label="t('Value at risk')" :value="money(atRisk)" icon="coins" />
        </div>
        <UiCard :padded="false">
            <UiTable
                :rows="lots"
                :columns="[{ key: 'product', label: t('Product') }, { key: 'location', label: t('Shelf') }, { key: 'quantity', label: t('Quantity'), align: 'end' }, { key: 'expires_on', label: t('Expires') }, { key: 'value', label: t('Value'), align: 'end' }, { key: 'actions', label: '' }]"
            >
                <template #cell-product="{ row }"><p class="font-medium">{{ row.product }}</p><p v-if="row.code" class="num text-xs text-muted">{{ t('Lot') }} {{ row.code }}</p></template>
                <template #cell-location="{ row }"><span class="text-muted">{{ row.location }}</span></template>
                <template #cell-quantity="{ row }"><span class="num">{{ row.quantity }} {{ t(row.uom) }}</span></template>
                <template #cell-expires_on="{ row }">
                    <span class="num">{{ new Date(row.expires_on).toLocaleDateString() }}</span>
                    <UiBadge v-if="row.expired" tone="danger" class="ms-2">{{ t('Expired') }}</UiBadge>
                    <UiBadge v-else :tone="row.days_left <= 7 ? 'warning' : 'neutral'" class="ms-2">{{ t(':count days left', { count: row.days_left }) }}</UiBadge>
                </template>
                <template #cell-value="{ row }"><span class="num">{{ money(row.value) }}</span></template>
                <template #cell-actions="{ row }"><UiButton v-if="can('stock.adjust')" size="sm" variant="ghost" icon="trash-2" class="text-danger" @click="scrap(row)">{{ t('Write off') }}</UiButton></template>
                <template #empty><UiEmptyState icon="calendar-x" :title="t('Nothing expiring')" :description="t('Give receipts an expiry date to follow lots here.')" /></template>
            </UiTable>
        </UiCard>
    </AdminLayout>
</template>
