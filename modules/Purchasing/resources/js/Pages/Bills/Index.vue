<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

/** Accounts payable: every bill we owe a supplier, by due date, and paying it in parts. */
const props = defineProps({ bills: Object, filters: Object, totals: Object, suppliers: Array });
const { t } = useTrans();
const { money, major } = useMoney();
const { can } = useCan();
const tabs = computed(() => [['open', t('To pay')], ['paid', t('Paid')], ['all', t('All')]]);
const methods = computed(() => ({ cash: t('Cash'), bank: t('Bank transfer'), wallet: t('Wallet') }));

const paying = ref(null);
const pay = useForm({ amount: '', method: 'cash', reference: '' });
function startPay(bill) {
    paying.value = bill;
    pay.reset();
    pay.clearErrors();
    pay.amount = major(bill.balance);
}
function submitPay() {
    pay.post(route('admin.bills.pay', paying.value.id), { preserveScroll: true, onSuccess: () => (paying.value = null) });
}

const adding = ref(false);
const today = new Date().toISOString().slice(0, 10);
const bill = useForm({ supplier_id: props.suppliers[0]?.id ?? null, total: '', supplier_reference: '', bill_date: today, due_on: today });
function submitBill() {
    bill.post(route('admin.bills.store'), { preserveScroll: true, onSuccess: () => ((adding.value = false), bill.reset()) });
}
function filter(extra) {
    router.get(route('admin.bills.index'), { ...props.filters, ...extra }, { preserveState: true, replace: true });
}
</script>

<template>
    <Head :title="t('Supplier bills')" />
    <AdminLayout :title="t('Supplier bills')">
        <UiPageHeader :title="t('Supplier bills')" :description="t('What the shop owes its suppliers, oldest due first.')">
            <UiButton v-if="can('purchases.manage')" variant="secondary" icon="plus" @click="adding = true">{{ t('Add a bill') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Owed to suppliers')" :value="money(totals.owed)" icon="receipt-text" />
            <UiStatCard :label="t('Overdue')" :value="money(totals.overdue)" icon="triangle-alert" :tone="totals.overdue ? 'danger' : 'success'" />
            <UiStatCard :label="t('Due in 7 days')" :value="money(totals.due_week)" icon="calendar" :tone="totals.due_week ? 'warning' : 'neutral'" />
        </div>

        <div class="mb-4 flex flex-wrap items-center gap-3">
            <div class="inline-flex rounded-control border border-line bg-surface p-1">
                <button v-for="[key, label] in tabs" :key="key" type="button" class="rounded-control px-4 py-1.5 text-sm font-medium" :class="filters.state === key ? 'bg-primary text-primary-fg' : 'text-muted hover:text-ink'" @click="filter({ state: key, page: undefined })">{{ label }}</button>
            </div>
            <UiSelect :model-value="filters.supplier" class="w-56" :options="suppliers.map((s) => ({ value: s.id, label: s.name }))" :placeholder="t('All suppliers')" @update:model-value="(v) => filter({ supplier: v || undefined, page: undefined })" />
        </div>

        <UiCard :padded="false">
            <UiTable
                :rows="bills.data"
                :columns="[{ key: 'number', label: t('Bill') }, { key: 'supplier', label: t('Supplier') }, { key: 'due_on', label: t('Due') }, { key: 'total', label: t('Total'), align: 'end' }, { key: 'balance', label: t('Left to pay'), align: 'end' }, { key: 'actions', label: '' }]"
            >
                <template #cell-number="{ row }">
                    <p class="num font-medium">{{ row.number }}</p>
                    <p class="text-xs text-muted">
                        <Link v-if="row.order" :href="route('admin.purchases.show', row.order.id)" class="num hover:text-ink">{{ row.order.number }}</Link>
                        <span v-if="row.reference" class="num"> · {{ row.reference }}</span>
                    </p>
                </template>
                <template #cell-due_on="{ row }">
                    <span class="num" :class="row.overdue ? 'font-medium text-danger' : 'text-muted'">{{ new Date(row.due_on).toLocaleDateString() }}</span>
                    <UiBadge v-if="row.overdue" tone="danger" class="ms-2">{{ t('Overdue') }}</UiBadge>
                </template>
                <template #cell-total="{ row }"><span class="num">{{ money(row.total) }}</span></template>
                <template #cell-balance="{ row }">
                    <span v-if="row.balance" class="num font-medium">{{ money(row.balance) }}</span>
                    <UiBadge v-else tone="success">{{ t('Paid') }}</UiBadge>
                    <p v-for="(p, i) in row.payments" :key="i" class="num text-xs text-muted">{{ p.paid_on }} · {{ methods[p.method] }} · {{ money(p.amount) }}</p>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton v-if="row.balance && can('payables.pay')" size="sm" icon="banknote" @click="startPay(row)">{{ t('Pay') }}</UiButton>
                </template>
                <template #empty><UiEmptyState icon="receipt-text" :title="t('No bills here')" :description="t('Bills appear when purchase orders are received.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="bills.links" /></div>
        </UiCard>

        <UiModal :model-value="!!paying" :title="paying ? t('Pay :number', { number: paying.number }) : ''" size="sm" @update:model-value="paying = null">
            <div v-if="paying" class="space-y-4">
                <p class="text-sm text-muted">{{ paying.supplier }} · {{ t('Left to pay') }} <span class="num font-medium text-ink">{{ money(paying.balance) }}</span></p>
                <UiInput v-model="pay.amount" inputmode="decimal" dir="ltr" :label="t('Amount')" :error="pay.errors.amount" />
                <UiSelect v-model="pay.method" :label="t('Paid by')" :options="methods" />
                <UiInput v-model="pay.reference" :label="t('Reference')" :placeholder="t('Transfer or receipt number')" />
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="paying = null">{{ t('Back') }}</UiButton>
                <UiButton icon="banknote" :loading="pay.processing" @click="submitPay">{{ t('Record payment') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="adding" :title="t('Add a bill')" size="sm">
            <div class="space-y-4">
                <UiSelect v-model="bill.supplier_id" :label="t('Supplier')" :options="suppliers.map((s) => ({ value: s.id, label: s.name }))" :error="bill.errors.supplier_id" />
                <UiInput v-model="bill.total" inputmode="decimal" dir="ltr" :label="t('Total')" :error="bill.errors.total" />
                <UiInput v-model="bill.supplier_reference" :label="t('Supplier invoice')" />
                <div class="grid grid-cols-2 gap-3">
                    <UiInput v-model="bill.bill_date" type="date" dir="ltr" :label="t('Date')" :error="bill.errors.bill_date" />
                    <UiInput v-model="bill.due_on" type="date" dir="ltr" :label="t('Due')" :error="bill.errors.due_on" />
                </div>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="adding = false">{{ t('Back') }}</UiButton>
                <UiButton icon="save" :loading="bill.processing" @click="submitBill">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
