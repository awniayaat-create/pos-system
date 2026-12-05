<script setup>
import { computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiPageHeader, UiPagination, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

defineProps({ orders: Object, filters: Object, suggested: Number });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const states = computed(() => ({ draft: [t('Draft'), 'warning'], sent: [t('Sent'), 'info'], received: [t('Received'), 'success'], cancelled: [t('Cancelled'), 'neutral'] }));
const when = (d) => (d ? new Date(d).toLocaleDateString() : '—');
</script>

<template>
    <Head :title="t('Purchase orders')" />
    <AdminLayout :title="t('Purchase orders')">
        <UiPageHeader :title="t('Purchase orders')" :description="t('Ask suppliers for goods, receive them onto the shelf, and the bill follows by itself.')">
            <UiButton v-if="can('purchases.manage') && suggested" variant="secondary" icon="sparkles" :href="route('admin.purchases.create', { suggest: 1 })">{{ t('Order what is running low (:count)', { count: suggested }) }}</UiButton>
            <UiButton v-if="can('purchases.manage')" icon="plus" :href="route('admin.purchases.create')">{{ t('New purchase order') }}</UiButton>
        </UiPageHeader>
        <div class="mb-4 inline-flex flex-wrap rounded-control border border-line bg-surface p-1">
            <Link v-for="s in [null, 'draft', 'sent', 'received', 'cancelled']" :key="s ?? 'all'" :href="route('admin.purchases.index', s ? { state: s } : {})" class="rounded-control px-4 py-1.5 text-sm font-medium" :class="filters.state === s ? 'bg-primary text-primary-fg' : 'text-muted hover:text-ink'">
                {{ s ? states[s][0] : t('All') }}
            </Link>
        </div>
        <UiCard :padded="false">
            <UiTable
                clickable
                :rows="orders.data"
                :columns="[{ key: 'number', label: t('Number') }, { key: 'supplier', label: t('Supplier') }, { key: 'expected_on', label: t('Needed by') }, { key: 'total', label: t('Total'), align: 'end' }, { key: 'state', label: t('State') }]"
                @row-click="(row) => router.visit(route('admin.purchases.show', row.id))"
            >
                <template #cell-number="{ row }"><span class="num font-medium">{{ row.number }}</span><p class="num text-xs text-muted">{{ when(row.created_at) }}</p></template>
                <template #cell-expected_on="{ row }"><span class="num text-muted">{{ when(row.expected_on) }}</span></template>
                <template #cell-total="{ row }"><span class="num">{{ money(row.total) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="states[row.state][1]">{{ states[row.state][0] }}</UiBadge></template>
                <template #empty><UiEmptyState icon="shopping-bag" :title="t('No purchase orders yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="orders.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
