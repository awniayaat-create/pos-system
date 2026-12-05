<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiPageHeader, UiPagination, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import CustomerForm from '../../Components/CustomerForm.vue';

const props = defineProps({ customers: Object, filters: Object, totals: Object });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const filters = reactive({ search: props.filters.search ?? '', debtors: props.filters.debtors ?? false });
const creating = ref(false);
let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.customers.index'), { search: filters.search || undefined, debtors: filters.debtors ? 1 : undefined }, { preserveState: true, replace: true }), 250);
});
</script>

<template>
    <Head :title="t('Customers')" />
    <AdminLayout :title="t('Customers')">
        <UiPageHeader :title="t('Customers')" :description="t('People who buy from you, and what they owe.')">
            <UiButton v-if="can('customers.edit')" icon="user-plus" @click="creating = true">{{ t('New customer') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Owed by customers')" :value="money(totals.receivable)" icon="hand-coins" tone="warning" />
            <UiStatCard :label="t('Customers with a balance')" :value="String(totals.debtors)" icon="users-round" tone="info" />
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-4 border-b border-line p-4">
                <UiInput v-model="filters.search" type="search" :placeholder="t('Search name or phone')" class="min-w-64 flex-1" />
                <UiToggle v-model="filters.debtors" :label="t('Only customers who owe')" />
            </div>
            <UiTable
                clickable
                :rows="customers.data"
                :columns="[{ key: 'name', label: t('Name') }, { key: 'phone', label: t('Phone') }, { key: 'credit', label: t('Credit') }, { key: 'balance', label: t('Balance'), align: 'end' }]"
                @row-click="(row) => router.visit(route('admin.customers.show', row.id))"
            >
                <template #cell-name="{ row }">
                    <span class="font-medium">{{ row.name }}</span>
                    <UiBadge v-if="!row.is_active" class="ms-2">{{ t('Inactive') }}</UiBadge>
                </template>
                <template #cell-phone="{ row }"><span class="num text-muted" dir="ltr">{{ row.phone ?? '—' }}</span></template>
                <template #cell-credit="{ row }">
                    <span v-if="!row.allow_credit" class="text-muted">—</span>
                    <span v-else-if="row.credit_limit" class="num">{{ money(row.credit_limit) }}</span>
                    <UiBadge v-else tone="info">{{ t('No limit') }}</UiBadge>
                </template>
                <template #cell-balance="{ row }">
                    <span class="num font-medium" :class="row.balance > 0 ? 'text-danger' : row.balance < 0 ? 'text-success' : 'text-muted'">{{ money(row.balance) }}</span>
                </template>
                <template #empty><UiEmptyState icon="users-round" :title="t('No customers yet')" :description="t('Add customers here or from the cashier screen.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="customers.links" /></div>
        </UiCard>

        <CustomerForm v-model="creating" />
    </AdminLayout>
</template>
