<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiPageHeader, UiPagination, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ type: String, pickings: Object, filters: Object });
const { t } = useTrans();
const { can } = useCan();
const states = computed(() => ({ draft: [t('Draft'), 'warning'], done: [t('Validated'), 'success'], cancelled: [t('Cancelled'), 'neutral'] }));
const when = (iso) => (iso ? new Date(iso).toLocaleDateString() : '—');
</script>

<template>
    <Head :title="t('Receipts & transfers')" />
    <AdminLayout :title="t('Receipts & transfers')">
        <UiPageHeader :title="t('Receipts & transfers')" :description="t('Goods from suppliers, and goods moved between your locations.')">
            <UiButton v-if="can('stock.adjust')" icon="plus" :href="route('admin.pickings.create', { type })">{{ type === 'receipt' ? t('New receipt') : t('New transfer') }}</UiButton>
        </UiPageHeader>
        <div class="mb-4 inline-flex rounded-control border border-line bg-surface p-1">
            <Link v-for="tab in ['receipt', 'transfer']" :key="tab" :href="route('admin.pickings.index', { type: tab })" class="rounded-control px-4 py-1.5 text-sm font-medium" :class="type === tab ? 'bg-primary text-primary-fg' : 'text-muted hover:text-ink'">
                {{ tab === 'receipt' ? t('Goods receipts') : t('Transfers') }}
            </Link>
        </div>
        <UiCard :padded="false">
            <UiTable
                clickable
                :rows="pickings.data"
                :columns="[{ key: 'number', label: t('Number') }, { key: 'partner', label: type === 'receipt' ? t('Supplier') : t('From → To') }, { key: 'reference', label: t('Reference') }, { key: 'lines_count', label: t('Lines'), align: 'end' }, { key: 'date', label: t('Date') }, { key: 'state', label: t('State') }]"
                @row-click="(row) => router.visit(route('admin.pickings.edit', row.id))"
            >
                <template #cell-number="{ row }"><span class="num font-medium">{{ row.number }}</span></template>
                <template #cell-partner="{ row }">
                    <span v-if="type === 'receipt'">{{ row.supplier?.name ?? '—' }} <span class="text-muted">→ {{ row.to?.name }}</span></span>
                    <span v-else>{{ row.from?.name }} → {{ row.to?.name }}</span>
                </template>
                <template #cell-reference="{ row }"><span class="text-muted">{{ row.reference ?? '—' }}</span></template>
                <template #cell-date="{ row }"><span class="num text-muted">{{ when(row.done_at ?? row.created_at) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="states[row.state][1]">{{ states[row.state][0] }}</UiBadge></template>
                <template #empty><UiEmptyState icon="truck" :title="type === 'receipt' ? t('No receipts yet') : t('No transfers yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="pickings.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
