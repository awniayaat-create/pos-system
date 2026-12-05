<script setup>
import { computed, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiIcon, UiInput, UiPageHeader, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import ReportFilters from '../../Components/ReportFilters.vue';
import { useReportFormat } from '../../Components/useReportFormat';

const props = defineProps({ filters: Object, registers: Array, categories: Array, canProfit: Boolean, rows: Array, totals: Object });
const { t } = useTrans();
const f = useReportFormat();
const filterBar = ref(null);
const extra = reactive({ category: props.filters.category ?? null, search: props.filters.search ?? '' });
const extraQuery = computed(() => ({ category: extra.category || undefined, search: extra.search || undefined }));
const csvUrl = computed(() => route('admin.reports.products.csv', filterBar.value?.query() ?? { ...props.filters, ...extraQuery.value }));

const sort = ref('net');
const sorted = computed(() => [...props.rows].sort((a, b) => (sort.value === 'name' ? a.name.localeCompare(b.name) : Number(b[sort.value] ?? 0) - Number(a[sort.value] ?? 0))));
const sortOptions = computed(() => [
    { value: 'net', label: t('Net sales') },
    { value: 'quantity', label: t('Quantity') },
    ...(props.canProfit ? [{ value: 'profit', label: t('Profit') }, { value: 'margin', label: t('Margin') }] : []),
    { value: 'name', label: t('Name') },
]);
const columns = computed(() => [
    { key: 'name', label: t('Product') },
    { key: 'quantity', label: t('Quantity'), align: 'end' },
    { key: 'discount', label: t('Discounts'), align: 'end' },
    { key: 'net', label: t('Net'), align: 'end' },
    { key: 'total', label: t('Sales'), align: 'end' },
    ...(props.canProfit
        ? [{ key: 'cost', label: t('Cost'), align: 'end' }, { key: 'profit', label: t('Profit'), align: 'end' }, { key: 'margin', label: t('Margin'), align: 'end' }]
        : []),
]);
</script>

<template>
    <Head :title="t('Products report')" />
    <AdminLayout :title="t('Products report')">
        <UiPageHeader :title="t('Products report')" :description="t('What sold, how much, and what it earned.')">
            <a :href="csvUrl" class="inline-flex items-center gap-2 rounded-control border border-line bg-surface px-4 py-2 text-sm font-medium text-ink hover:bg-surface-2">
                <UiIcon name="file-down" :size="16" />{{ t('Export CSV') }}
            </a>
        </UiPageHeader>

        <ReportFilters ref="filterBar" :filters="filters" :registers="registers" :extra="extraQuery" route-name="admin.reports.products" class="mb-6">
            <UiSelect v-model="extra.category" :options="categories" :placeholder="t('All categories')" :label="t('Category')" class="w-48" />
        </ReportFilters>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Net sales')" :value="f.money(totals.net)" icon="banknote" :hint="t('Before tax')" />
            <UiStatCard :label="t('Products sold')" :value="String(rows.length)" icon="package" tone="info" />
            <UiStatCard v-if="canProfit" :label="t('Gross profit')" :value="f.money(totals.profit)" icon="trending-up" tone="success" />
            <UiStatCard v-else :label="t('Sales')" :value="f.money(totals.total)" icon="receipt" tone="success" />
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-4 border-b border-line p-4">
                <UiInput v-model="extra.search" type="search" :placeholder="t('Search products')" class="min-w-64 flex-1" />
                <label class="flex items-center gap-2 text-sm text-muted">
                    {{ t('Sort by') }}
                    <UiSelect v-model="sort" :options="sortOptions" class="w-40" />
                </label>
            </div>
            <UiTable row-key="product_id" :rows="sorted" :columns="columns">
                <template #cell-name="{ row }">
                    <p class="font-medium">{{ row.name }}</p>
                    <p class="text-xs text-muted">{{ row.category ?? t('No category') }}</p>
                </template>
                <template #cell-quantity="{ row }">
                    {{ row.quantity }}
                    <span v-if="Number(row.returned) > 0" class="block text-xs text-warning">{{ t(':count returned', { count: row.returned }) }}</span>
                </template>
                <template #cell-discount="{ row }"><span class="text-muted">{{ row.discount ? f.money(row.discount) : '—' }}</span></template>
                <template #cell-net="{ row }"><span class="font-medium">{{ f.money(row.net) }}</span></template>
                <template #cell-total="{ row }">{{ f.money(row.total) }}</template>
                <template #cell-cost="{ row }"><span class="text-muted">{{ f.money(row.cost) }}</span></template>
                <template #cell-profit="{ row }"><span :class="row.profit < 0 ? 'text-danger' : 'text-success'">{{ f.money(row.profit) }}</span></template>
                <template #cell-margin="{ row }">{{ f.percent(row.margin) }}</template>
                <template #empty><UiEmptyState icon="chart-line" :title="t('No sales in this period')" :description="t('Pick another period or register.')" /></template>
            </UiTable>
            <p v-if="rows.length >= 500" class="border-t border-line p-4 text-sm text-muted">{{ t('Showing the top 500 products. Export CSV for all of them.') }}</p>
        </UiCard>
    </AdminLayout>
</template>
