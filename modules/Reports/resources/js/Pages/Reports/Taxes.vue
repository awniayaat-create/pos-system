<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiIcon, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import ReportFilters from '../../Components/ReportFilters.vue';
import { useReportFormat } from '../../Components/useReportFormat';

const props = defineProps({ filters: Object, registers: Array, summary: Object, taxes: Array, months: Array });
const { t } = useTrans();
const f = useReportFormat();
const filterBar = ref(null);

const xlsxUrl = computed(() => route('admin.reports.accounting', filterBar.value?.query() ?? props.filters));
const empty = computed(() => props.summary.orders === 0 && props.summary.refunds === 0);
const taxRows = computed(() => props.taxes.map((r) => ({ ...r, key: r.id ?? 'none' })));

const taxColumns = computed(() => [
    { key: 'name', label: t('Tax') },
    { key: 'orders', label: t('Orders'), align: 'end' },
    { key: 'sales_base', label: t('Taxable sales'), align: 'end' },
    { key: 'sales_tax', label: t('Tax collected'), align: 'end' },
    { key: 'refund_tax', label: t('Refunded tax'), align: 'end' },
    { key: 'tax', label: t('Net tax'), align: 'end' },
]);
const monthColumns = computed(() => [
    { key: 'month', label: t('Month') },
    { key: 'orders', label: t('Orders'), align: 'end' },
    { key: 'net', label: t('Net before tax'), align: 'end' },
    { key: 'tax', label: t('Tax'), align: 'end' },
    { key: 'refunded', label: t('Refunded'), align: 'end' },
    { key: 'total', label: t('Sales'), align: 'end' },
]);
</script>

<template>
    <Head :title="t('Tax report')" />
    <AdminLayout :title="t('Tax report')">
        <UiPageHeader :title="t('Tax report')" :description="t('Tax collected by rate and by month, refunds taken off, for the tax return and the accountant.')">
            <a
                :href="xlsxUrl"
                data-test="accounting-xlsx"
                class="inline-flex items-center gap-2 rounded-control bg-primary px-4 py-2 text-sm font-medium text-primary-fg hover:bg-primary/90"
            >
                <UiIcon name="file-spreadsheet" :size="16" />{{ t('Excel for the accountant') }}
            </a>
        </UiPageHeader>

        <ReportFilters ref="filterBar" :filters="filters" :registers="registers" route-name="admin.reports.taxes" class="mb-6" />

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Net before tax')" :value="f.money(summary.net)" icon="banknote" />
            <UiStatCard :label="t('Tax')" :value="f.money(summary.tax)" icon="landmark" tone="info" />
            <UiStatCard :label="t('Sales')" :value="f.money(summary.total)" icon="receipt" tone="success" :hint="t('After refunds, tax included')" />
        </div>

        <UiCard v-if="empty">
            <UiEmptyState icon="landmark" :title="t('No sales in this period')" :description="t('Pick another period or register.')" />
        </UiCard>

        <template v-else>
            <UiCard :title="t('By tax rate')" class="mb-6" :padded="false">
                <UiTable row-key="key" :rows="taxRows" :columns="taxColumns">
                    <template #cell-name="{ row }">
                        <span :class="row.id ? 'font-medium' : 'text-muted'">{{ row.name ?? t('No tax') }}</span>
                    </template>
                    <template #cell-sales_base="{ value }"><span class="num">{{ f.money(value) }}</span></template>
                    <template #cell-sales_tax="{ value }"><span class="num">{{ f.money(value) }}</span></template>
                    <template #cell-refund_tax="{ value }"><span class="num text-warning">{{ f.money(value) }}</span></template>
                    <template #cell-tax="{ value }"><span class="num font-semibold">{{ f.money(value) }}</span></template>
                </UiTable>
            </UiCard>

            <UiCard :title="t('By month')" :padded="false">
                <UiTable row-key="month" :rows="months" :columns="monthColumns">
                    <template #cell-net="{ value }"><span class="num">{{ f.money(value) }}</span></template>
                    <template #cell-tax="{ value }"><span class="num">{{ f.money(value) }}</span></template>
                    <template #cell-refunded="{ value }"><span class="num text-warning">{{ f.money(value) }}</span></template>
                    <template #cell-total="{ value }"><span class="num font-semibold">{{ f.money(value) }}</span></template>
                </UiTable>
            </UiCard>
        </template>
    </AdminLayout>
</template>
