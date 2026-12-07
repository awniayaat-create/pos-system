<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiIcon, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import BarChart from '../../Components/BarChart.vue';
import ReportFilters from '../../Components/ReportFilters.vue';
import { useReportFormat } from '../../Components/useReportFormat';

const props = defineProps({
    filters: Object, registers: Array, canProfit: Boolean, summary: Object,
    byDay: Array, byHour: Array, byPayment: Array, byUser: Array, byRegister: Array, byCategory: Array,
});
const { t } = useTrans();
const f = useReportFormat();
const filterBar = ref(null);

const view = ref({ day: 'chart', hour: 'chart' });
const ordersText = (n) => t(':count orders', { count: n });
const dayRows = computed(() => props.byDay.map((d) => ({ key: d.date, label: f.dayLong(d.date), short: f.dayShort(d.date), value: d.total, detail: ordersText(d.orders), orders: d.orders, date: d.date })));
const hourRows = computed(() => props.byHour.map((h) => ({ key: h.hour, label: f.hour(h.hour), short: String(h.hour), value: h.total, detail: ordersText(h.orders), orders: h.orders })));
const empty = computed(() => props.summary.orders === 0 && props.summary.refunds === 0);
const csvUrl = computed(() => route('admin.reports.sales.csv', filterBar.value?.query() ?? props.filters));

const groupColumns = computed(() => [
    { key: 'name', label: t('Name') },
    { key: 'orders', label: t('Orders'), align: 'end' },
    { key: 'total', label: t('Sales'), align: 'end' },
    ...(props.canProfit ? [{ key: 'profit', label: t('Profit'), align: 'end' }] : []),
]);
</script>

<template>
    <Head :title="t('Sales report')" />
    <AdminLayout :title="t('Sales report')">
        <UiPageHeader :title="t('Sales report')" :description="t('Sales, refunds and payments for a period, by the shop local time.')">
            <a :href="csvUrl" class="inline-flex items-center gap-2 rounded-control border border-line bg-surface px-4 py-2 text-sm font-medium text-ink hover:bg-surface-2">
                <UiIcon name="file-down" :size="16" />{{ t('Export CSV') }}
            </a>
        </UiPageHeader>

        <ReportFilters ref="filterBar" :filters="filters" :registers="registers" route-name="admin.reports.sales" class="mb-6" />

        <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <UiStatCard :label="t('Sales')" :value="f.money(summary.total)" icon="banknote" :hint="t('After refunds, tax included')" />
            <UiStatCard :label="t('Orders')" :value="String(summary.orders)" icon="receipt" tone="info" :hint="t('Average ticket') + ': ' + f.money(summary.average)" />
            <UiStatCard :label="t('Refunds')" :value="f.money(summary.refunded)" icon="undo-2" tone="warning" :hint="ordersText(summary.refunds)" />
            <UiStatCard
                v-if="canProfit"
                :label="t('Gross profit')"
                :value="f.money(summary.profit)"
                icon="trending-up"
                tone="success"
                :hint="t('Margin') + ': ' + f.percent(summary.margin)"
            />
            <UiStatCard v-else :label="t('Discounts')" :value="f.money(summary.discount)" icon="percent" tone="success" />
        </div>
        <p class="-mt-3 mb-6 text-sm text-muted">
            {{ t('Net before tax') }}: <span class="num text-ink">{{ f.money(summary.net) }}</span>
            · {{ t('Tax') }}: <span class="num text-ink">{{ f.money(summary.tax) }}</span>
            · {{ t('Discounts') }}: <span class="num text-ink">{{ f.money(summary.discount) }}</span>
            <template v-if="summary.service"> · {{ t('Service charge') }}: <span class="num text-ink">{{ f.money(summary.service) }}</span></template>
            <template v-if="summary.tips"> · {{ t('Tips') }}: <span class="num text-ink">{{ f.money(summary.tips) }}</span></template>
            <template v-if="canProfit"> · {{ t('Cost of goods') }}: <span class="num text-ink">{{ f.money(summary.cost) }}</span></template>
        </p>

        <UiCard v-if="empty" class="mb-6">
            <UiEmptyState icon="chart-column" :title="t('No sales in this period')" :description="t('Pick another period or register.')" />
        </UiCard>

        <template v-else>
            <div class="mb-6 grid gap-6 xl:grid-cols-5">
                <UiCard :title="t('Sales by day')" class="xl:col-span-3">
                    <template #actions>
                        <div class="flex rounded-control border border-line p-0.5 text-xs" role="group">
                            <button type="button" class="rounded px-2 py-1" :class="view.day === 'chart' ? 'bg-surface-2 text-ink' : 'text-muted'" @click="view.day = 'chart'">{{ t('Chart') }}</button>
                            <button type="button" class="rounded px-2 py-1" :class="view.day === 'table' ? 'bg-surface-2 text-ink' : 'text-muted'" @click="view.day = 'table'">{{ t('Table') }}</button>
                        </div>
                    </template>
                    <BarChart v-if="view.day === 'chart'" :rows="dayRows" :format="f.money" :compact="f.compact" :aria-label="t('Sales by day')" />
                    <div v-else class="max-h-64 overflow-y-auto">
                        <UiTable row-key="key" :rows="dayRows" :columns="[{ key: 'label', label: t('Date') }, { key: 'orders', label: t('Orders'), align: 'end' }, { key: 'value', label: t('Sales'), align: 'end' }]">
                            <template #cell-value="{ row }">{{ f.money(row.value) }}</template>
                        </UiTable>
                    </div>
                </UiCard>
                <UiCard :title="t('Sales by hour')" class="xl:col-span-2">
                    <template #actions>
                        <div class="flex rounded-control border border-line p-0.5 text-xs" role="group">
                            <button type="button" class="rounded px-2 py-1" :class="view.hour === 'chart' ? 'bg-surface-2 text-ink' : 'text-muted'" @click="view.hour = 'chart'">{{ t('Chart') }}</button>
                            <button type="button" class="rounded px-2 py-1" :class="view.hour === 'table' ? 'bg-surface-2 text-ink' : 'text-muted'" @click="view.hour = 'table'">{{ t('Table') }}</button>
                        </div>
                    </template>
                    <BarChart v-if="view.hour === 'chart'" :rows="hourRows" :format="f.money" :compact="f.compact" :tick-every="3" :aria-label="t('Sales by hour')" />
                    <div v-else class="max-h-64 overflow-y-auto">
                        <UiTable row-key="key" :rows="hourRows.filter((r) => r.orders || r.value)" :columns="[{ key: 'label', label: t('Hour') }, { key: 'orders', label: t('Orders'), align: 'end' }, { key: 'value', label: t('Sales'), align: 'end' }]">
                            <template #cell-value="{ row }">{{ f.money(row.value) }}</template>
                        </UiTable>
                    </div>
                </UiCard>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <UiCard :title="t('By payment method')" :padded="false">
                    <UiTable :rows="byPayment" :columns="[{ key: 'name', label: t('Method') }, { key: 'orders', label: t('Orders'), align: 'end' }, { key: 'amount', label: t('Amount'), align: 'end' }]">
                        <template #cell-amount="{ row }">{{ f.money(row.amount) }}</template>
                    </UiTable>
                </UiCard>
                <UiCard :title="t('By category')" :padded="false">
                    <UiTable
                        :rows="byCategory"
                        row-key="name"
                        :columns="[{ key: 'name', label: t('Category') }, { key: 'net', label: t('Net'), align: 'end' }, { key: 'total', label: t('Sales'), align: 'end' }, ...(canProfit ? [{ key: 'profit', label: t('Profit'), align: 'end' }] : [])]"
                    >
                        <template #cell-name="{ row }">{{ row.name ?? t('No category') }}</template>
                        <template #cell-net="{ row }">{{ f.money(row.net) }}</template>
                        <template #cell-total="{ row }">{{ f.money(row.total) }}</template>
                        <template #cell-profit="{ row }"><span :class="row.profit < 0 ? 'text-danger' : ''">{{ f.money(row.profit) }}</span></template>
                    </UiTable>
                </UiCard>
                <UiCard :title="t('By cashier')" :padded="false">
                    <UiTable :rows="byUser" :columns="groupColumns">
                        <template #cell-total="{ row }">{{ f.money(row.total) }}</template>
                        <template #cell-profit="{ row }">{{ f.money(row.profit) }}</template>
                    </UiTable>
                </UiCard>
                <UiCard :title="t('By register')" :padded="false">
                    <UiTable :rows="byRegister" :columns="groupColumns">
                        <template #cell-total="{ row }">{{ f.money(row.total) }}</template>
                        <template #cell-profit="{ row }">{{ f.money(row.profit) }}</template>
                    </UiTable>
                </UiCard>
            </div>
        </template>
    </AdminLayout>
</template>
