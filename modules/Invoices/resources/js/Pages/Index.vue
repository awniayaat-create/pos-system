<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiPageHeader, UiPagination, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { statusTone, useStatusLabels } from '../status';

const props = defineProps({ docs: Object, filters: Object, summary: Object });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const labels = useStatusLabels();
const q = ref(props.filters.q);
const status = ref(props.filters.status ?? '');
const go = (extra = {}) => router.get(route('admin.invoices.index'), { kind: props.filters.kind, status: status.value || undefined, q: q.value || undefined, ...extra }, { preserveState: true, replace: true });
const isQuote = computed(() => props.filters.kind === 'quote');
const statuses = computed(() => (isQuote.value ? ['draft', 'sent', 'accepted', 'declined', 'invoiced'] : ['draft', 'posted', 'paid']));
</script>

<template>
    <Head :title="t('Invoices & quotations')" />
    <AdminLayout :title="t('Invoices & quotations')">
        <UiPageHeader :title="t('Invoices & quotations')" :description="t('Quotations and invoices for companies and wholesale customers. A posted invoice takes stock, goes on the customer’s account and into the journal.')">
            <UiButton v-if="can('invoices.manage')" :href="route('admin.invoices.create', { kind: filters.kind })" icon="plus">{{ isQuote ? t('New quotation') : t('New invoice') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Owed on invoices')" :value="money(summary.owed)" icon="file-text" />
            <UiStatCard :label="t('Overdue')" :value="money(summary.overdue)" icon="triangle-alert" :tone="summary.overdue ? 'danger' : 'success'" />
            <UiStatCard :label="t('Open quotations')" :value="summary.quotes_open" icon="file-check" />
        </div>

        <div class="mb-4 flex flex-wrap items-end gap-3">
            <div class="flex gap-2">
                <UiButton :variant="!isQuote ? 'primary' : 'secondary'" @click="status = ''; go({ kind: 'invoice', status: undefined })">{{ t('Invoices') }}</UiButton>
                <UiButton :variant="isQuote ? 'primary' : 'secondary'" @click="status = ''; go({ kind: 'quote', status: undefined })">{{ t('Quotations') }}</UiButton>
            </div>
            <form class="ms-auto flex flex-wrap items-end gap-3" @submit.prevent="go()">
                <UiSelect v-model="status" class="w-40" :label="t('Status')" :options="[{ value: '', label: t('Everyone') }, ...statuses.map((s) => ({ value: s, label: labels[s] }))]" @change="go()" />
                <UiInput v-model="q" :label="t('Search')" :placeholder="t('Number or customer')" />
            </form>
        </div>

        <UiCard :padded="false">
            <UiTable clickable :rows="docs.data" :columns="[{ key: 'number', label: t('Number') }, { key: 'customer', label: t('Customer') }, { key: 'issue_date', label: t('Date') }, { key: 'status', label: t('Status') }, { key: 'total', label: t('Total'), align: 'end' }, { key: 'balance', label: t('Left to pay'), align: 'end' }]" @row-click="(r) => router.visit(route('admin.invoices.show', r.id))">
                <template #cell-number="{ row }"><span class="num font-medium">{{ row.number ?? t('Draft') }}</span></template>
                <template #cell-issue_date="{ row }"><span class="num">{{ row.issue_date }}</span><span v-if="row.due_date" class="num block text-xs" :class="row.overdue ? 'text-danger' : 'text-muted'">{{ t('Due') }} {{ row.due_date }}</span></template>
                <template #cell-status="{ row }"><UiBadge :tone="row.overdue ? 'danger' : statusTone[row.status]">{{ row.overdue ? t('Overdue') : labels[row.status] }}</UiBadge></template>
                <template #cell-total="{ row }">{{ money(row.total) }}</template>
                <template #cell-balance="{ row }"><span v-if="row.kind === 'invoice' && row.status !== 'draft'">{{ money(row.balance) }}</span><span v-else class="text-muted">—</span></template>
                <template #empty><UiEmptyState icon="file-text" :title="isQuote ? t('No quotations yet') : t('No invoices yet')" /></template>
            </UiTable>
        </UiCard>
        <UiPagination class="mt-4" :links="docs.links" />
    </AdminLayout>
</template>
