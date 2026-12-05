<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ methods: Array, types: Array, currencies: Array, wallets: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const form = useForm({ name: '', type: 'cash', is_active: true, sort: 0, journal_code: '', currency: null, wallet: null, merchant_qr: '', require_reference: false });
const walletLabel = { qicard: 'Qi Card', zaincash: 'ZainCash', fastpay: 'FastPay', fib: 'FIB', asiahawala: 'AsiaHawala', other: 'Other' };
const typeLabel = { cash: 'Cash', card: 'Card', transfer: 'Transfer / wallet', credit: 'Customer account (debt)', voucher: 'Gift card', points: 'Loyalty points', foreign_cash: 'Foreign banknotes' };

function edit(m = null) {
    editing.value = m;
    form.clearErrors();
    Object.assign(form, { name: m?.name ?? '', type: m?.type ?? 'cash', is_active: m?.is_active ?? true, sort: m?.sort ?? props.methods.length, journal_code: m?.journal_code ?? '', currency: m?.currency ?? props.currencies[0], wallet: m?.wallet ?? 'other', merchant_qr: m?.merchant_qr ?? '', require_reference: m?.require_reference ?? false });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.payment-methods.update', editing.value.id), opts) : form.post(route('admin.payment-methods.store'), opts);
}
</script>

<template>
    <Head :title="t('Payment methods')" />
    <AdminLayout :title="t('Payment methods')">
        <UiPageHeader :title="t('Payment methods')" :description="t('How customers can pay at the cashier.')">
            <UiButton icon="plus" @click="edit()">{{ t('New method') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="methods" :columns="[{ key: 'name', label: t('Name') }, { key: 'type', label: t('Type') }, { key: 'is_active', label: t('Status') }]" @row-click="edit">
                <template #cell-type="{ row }"><UiBadge tone="primary">{{ t(typeLabel[row.type]) }}<template v-if="row.currency"> · {{ row.currency }}</template><template v-if="row.wallet && row.type === 'transfer'"> · {{ t(walletLabel[row.wallet]) }}</template></UiBadge></template>
                <template #cell-is_active="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
            </UiTable>
        </UiCard>
        <UiModal v-model="open" :title="editing ? t('Edit method') : t('New method')">
            <form id="pm-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiSelect v-model="form.type" :label="t('Type')" :options="types.map((v) => ({ value: v, label: t(typeLabel[v]) }))" />
                <UiSelect v-if="form.type === 'foreign_cash'" v-model="form.currency" :label="t('Currency')" :error="form.errors.currency" :options="currencies.map((c) => ({ value: c, label: c }))" />
                <template v-if="form.type === 'transfer'">
                    <UiSelect v-model="form.wallet" :label="t('Wallet')" :error="form.errors.wallet" :options="wallets.map((w) => ({ value: w, label: t(walletLabel[w]) }))" />
                    <UiInput v-model="form.merchant_qr" dir="ltr" :label="t('Shop QR or wallet number')" :hint="t('Shown as a QR code for the customer to scan and pay.')" :error="form.errors.merchant_qr" />
                    <UiToggle v-model="form.require_reference" :label="t('Ask for the transfer number')" :description="t('The cashier cannot finish the sale without it.')" />
                </template>
                <UiInput v-model="form.journal_code" :label="t('Accounting code')" :hint="t('Optional, for the accounting export.')" />
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="pm-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
