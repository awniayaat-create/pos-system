<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import CustomerForm from '../../Components/CustomerForm.vue';

const props = defineProps({ customer: Object, entries: Object, opening: Number, filters: Object, paymentMethods: Array, creditAvailable: Number });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const editing = ref(false);
const paying = ref(false);
const adjusting = ref(false);
const filters = reactive({ from: props.filters.from ?? '', to: props.filters.to ?? '' });
watch(filters, () => router.get(route('admin.customers.show', props.customer.id), { from: filters.from || undefined, to: filters.to || undefined }, { preserveState: true, replace: true }));

const pay = useForm({ amount: '', method_id: props.paymentMethods[0]?.id ?? null, note: '' });
const adjust = useForm({ amount: '', note: '' });
const submitPay = () => pay.post(route('admin.customers.payments', props.customer.id), { preserveScroll: true, onSuccess: () => { paying.value = false; pay.reset('amount', 'note'); } });
const submitAdjust = () => adjust.post(route('admin.customers.adjust', props.customer.id), { preserveScroll: true, onSuccess: () => { adjusting.value = false; adjust.reset(); } });

const types = computed(() => ({ sale: t('Sale on account'), refund: t('Refund'), payment: t('Payment received'), adjustment: t('Adjustment'), opening: t('Opening balance'), invoice: t('Invoice') }));
const tones = { sale: 'danger', refund: 'success', payment: 'success', adjustment: 'warning', opening: 'info', invoice: 'danger' };
const when = (iso) => new Date(iso).toLocaleString();
const exportUrl = computed(() => route('admin.customers.export', { customer: props.customer.id, from: filters.from || undefined, to: filters.to || undefined }));
</script>

<template>
    <Head :title="customer.name" />
    <AdminLayout :title="customer.name">
        <UiPageHeader :title="customer.name" :description="[customer.phone, customer.address].filter(Boolean).join(' · ')">
            <Link :href="route('admin.customers.index')" class="text-sm text-muted hover:text-ink">{{ t('All customers') }}</Link>
            <UiButton v-if="can('customers.edit')" variant="secondary" icon="settings" @click="editing = true">{{ t('Edit') }}</UiButton>
            <UiButton v-if="can('customers.adjust')" variant="secondary" icon="arrow-down-up" @click="adjusting = true">{{ t('Adjust') }}</UiButton>
            <UiButton v-if="can('customers.collect')" icon="hand-coins" @click="paying = true">{{ t('Receive payment') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Balance')" :value="money(customer.balance)" icon="wallet" :tone="customer.balance > 0 ? 'danger' : 'success'" :hint="customer.balance > 0 ? t('The customer owes this') : customer.balance < 0 ? t('Paid in advance') : null" />
            <UiStatCard :label="t('Credit limit')" :value="customer.allow_credit ? (customer.credit_limit ? money(customer.credit_limit) : t('No limit')) : t('No credit')" icon="credit-card" tone="info" />
            <UiStatCard :label="t('Credit left')" :value="creditAvailable === null ? t('No limit') : money(creditAvailable)" icon="circle-check" tone="primary" />
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-end gap-3 border-b border-line p-4">
                <p class="me-auto text-lg font-semibold">{{ t('Statement') }}</p>
                <UiInput v-model="filters.from" type="date" :label="t('From')" />
                <UiInput v-model="filters.to" type="date" :label="t('To')" />
                <a :href="exportUrl" class="inline-flex h-10 items-center gap-2 rounded-control border border-line px-3 text-sm hover:bg-ink/5"><UiIcon name="file-down" :size="16" /> CSV</a>
                <UiButton variant="secondary" icon="printer" onclick="window.print()">{{ t('Print') }}</UiButton>
            </div>
            <div v-if="filters.from" class="flex justify-between border-b border-line px-4 py-2 text-sm text-muted">
                <span>{{ t('Opening balance') }}</span><span class="num">{{ money(opening) }}</span>
            </div>
            <UiTable :rows="entries.data" :columns="[{ key: 'created_at', label: t('Date') }, { key: 'type', label: t('Type') }, { key: 'reference', label: t('Reference') }, { key: 'amount', label: t('Amount'), align: 'end' }, { key: 'balance_after', label: t('Balance'), align: 'end' }]">
                <template #cell-created_at="{ row }"><span class="num text-muted">{{ when(row.created_at) }}</span></template>
                <template #cell-type="{ row }">
                    <UiBadge :tone="tones[row.type]">{{ types[row.type] ?? row.type }}</UiBadge>
                    <p v-if="row.note" class="mt-1 text-xs text-muted">{{ row.note }}</p>
                </template>
                <template #cell-reference="{ row }">
                    <Link v-if="row.pos_order_id && can('orders.view')" :href="route('admin.orders.show', row.pos_order_id)" class="num text-primary hover:underline">{{ row.reference }}</Link>
                    <span v-else class="text-muted">{{ row.reference ?? '—' }}</span>
                    <p v-if="row.user" class="text-xs text-muted">{{ row.user.name }}</p>
                </template>
                <template #cell-amount="{ row }"><span class="num" :class="row.amount > 0 ? 'text-danger' : 'text-success'">{{ row.amount > 0 ? '+' : '' }}{{ money(row.amount) }}</span></template>
                <template #cell-balance_after="{ row }"><span class="num font-medium">{{ money(row.balance_after) }}</span></template>
                <template #empty><UiEmptyState icon="receipt" :title="t('Nothing on this account yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="entries.links" /></div>
        </UiCard>

        <CustomerForm v-model="editing" :customer="customer" />

        <UiModal v-model="paying" :title="t('Receive payment')">
            <form id="pay-form" class="space-y-4" @submit.prevent="submitPay">
                <UiInput v-model="pay.amount" inputmode="decimal" :label="t('Amount')" :error="pay.errors.amount" required autofocus />
                <UiSelect v-model="pay.method_id" :label="t('Paid by')" :options="paymentMethods.map((m) => ({ value: m.id, label: m.name }))" :error="pay.errors.method_id" />
                <UiInput v-model="pay.note" :label="t('Note')" />
                <p class="text-xs text-muted">{{ t('Cash taken at a register should be recorded from the cashier screen so it counts in the drawer.') }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="paying = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="pay-form" :loading="pay.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="adjusting" :title="t('Adjust balance')">
            <form id="adjust-form" class="space-y-4" @submit.prevent="submitAdjust">
                <UiInput v-model="adjust.amount" inputmode="decimal" :label="t('Amount')" :hint="t('Positive adds to what the customer owes, negative takes off.')" :error="adjust.errors.amount" required />
                <UiInput v-model="adjust.note" :label="t('Reason')" :error="adjust.errors.note" required />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="adjusting = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="adjust-form" :loading="adjust.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
