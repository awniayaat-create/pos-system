<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { statusTone, useStatusLabels } from '../status';

const props = defineProps({ doc: Object, methods: Array });
const { t } = useTrans();
const { money, major } = useMoney();
const { can } = useCan();
const labels = useStatusLabels();
const isQuote = props.doc.kind === 'quote';
const title = `${isQuote ? t('Quotation') : t('Invoice')} ${props.doc.number ?? t('Draft')}`;

const act = (name, data = {}, confirmText = null) => (!confirmText || confirm(confirmText)) && router.post(route(`admin.invoices.${name}`, props.doc.id), data, { preserveScroll: true });
const destroy = () => confirm(t('Delete this draft?')) && router.delete(route('admin.invoices.destroy', props.doc.id));

const payOpen = ref(false);
const pay = useForm({ amount: '', payment_method_id: props.methods[0]?.id ?? null, reference: '', paid_on: new Date().toISOString().slice(0, 10) });
function openPay() {
    pay.amount = String(major(props.doc.balance));
    payOpen.value = true;
}
const savePay = () => pay.post(route('admin.invoices.pay', props.doc.id), { preserveScroll: true, onSuccess: () => (payOpen.value = false) });
</script>

<template>
    <Head :title="title" />
    <AdminLayout :title="title">
        <UiPageHeader :title="title" :description="doc.customer?.name">
            <UiButton variant="secondary" icon="printer" :href="route('admin.invoices.print', doc.id)">{{ t('Print') }}</UiButton>
            <template v-if="can('invoices.manage')">
                <UiButton v-if="doc.editable" variant="secondary" icon="pencil" :href="route('admin.invoices.edit', doc.id)">{{ t('Edit') }}</UiButton>
                <template v-if="isQuote">
                    <UiButton v-if="doc.status === 'draft'" variant="secondary" icon="send" @click="act('status', { status: 'sent' })">{{ t('Mark as sent') }}</UiButton>
                    <UiButton v-if="['draft', 'sent'].includes(doc.status)" variant="secondary" icon="x" @click="act('status', { status: 'declined' })">{{ t('Declined') }}</UiButton>
                    <UiButton v-if="['draft', 'sent'].includes(doc.status)" variant="secondary" icon="check" @click="act('status', { status: 'accepted' })">{{ t('Accepted') }}</UiButton>
                    <UiButton v-if="!['declined', 'invoiced'].includes(doc.status)" icon="file-text" @click="act('convert')">{{ t('Make an invoice') }}</UiButton>
                </template>
                <template v-else>
                    <UiButton v-if="doc.status === 'draft'" icon="file-check" @click="act('post', {}, t('Post the invoice? Stock leaves and the customer owes the total. It cannot be edited after.'))">{{ t('Post invoice') }}</UiButton>
                    <UiButton v-if="doc.status === 'posted'" icon="banknote" @click="openPay">{{ t('Record a payment') }}</UiButton>
                </template>
            </template>
        </UiPageHeader>

        <div class="grid gap-6 lg:grid-cols-3">
            <UiCard :padded="false" class="lg:col-span-2">
                <table class="w-full text-sm">
                    <thead><tr class="border-b border-line text-muted"><th class="px-4 py-3 text-start font-medium">{{ t('Description') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Qty') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Price') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Total') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="(l, i) in doc.lines" :key="i" class="border-b border-line/60">
                            <td class="px-4 py-2">{{ l.description }}<span v-if="parseFloat(l.discount_percent)" class="text-xs text-success"> −{{ l.discount_percent }}%</span><span v-if="parseFloat(l.tax_percent)" class="text-xs text-muted"> + {{ t('Tax') }} {{ l.tax_percent }}%</span></td>
                            <td class="num px-4 py-2 text-end">{{ l.quantity }}</td><td class="num px-4 py-2 text-end">{{ money(l.unit_price) }}</td><td class="num px-4 py-2 text-end">{{ money(l.total) }}</td>
                        </tr>
                    </tbody>
                </table>
                <div class="space-y-1 p-4 text-sm">
                    <div class="flex justify-between"><span class="text-muted">{{ t('Subtotal') }}</span><span class="num">{{ money(doc.subtotal) }}</span></div>
                    <div v-if="doc.discount" class="flex justify-between text-success"><span>{{ t('Discounts') }}</span><span class="num">−{{ money(doc.discount) }}</span></div>
                    <div v-if="doc.tax" class="flex justify-between"><span class="text-muted">{{ t('Taxes') }}</span><span class="num">{{ money(doc.tax) }}</span></div>
                    <div class="flex justify-between text-lg font-bold"><span>{{ t('Total') }}</span><span class="num">{{ money(doc.total) }}</span></div>
                </div>
            </UiCard>
            <div class="space-y-4">
                <UiCard>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-muted">{{ t('Status') }}</span><UiBadge :tone="doc.overdue ? 'danger' : statusTone[doc.status]">{{ doc.overdue ? t('Overdue') : labels[doc.status] }}</UiBadge></div>
                        <div class="flex justify-between"><span class="text-muted">{{ t('Date') }}</span><span class="num">{{ doc.issue_date }}</span></div>
                        <div v-if="doc.due_date" class="flex justify-between"><span class="text-muted">{{ isQuote ? t('Valid until') : t('Due date') }}</span><span class="num">{{ doc.due_date }}</span></div>
                        <div v-if="doc.customer?.phone" class="flex justify-between"><span class="text-muted">{{ t('Phone') }}</span><span class="num" dir="ltr">{{ doc.customer.phone }}</span></div>
                        <div v-if="!isQuote && doc.status !== 'draft'" class="flex justify-between font-semibold"><span>{{ t('Left to pay') }}</span><span class="num">{{ money(doc.balance) }}</span></div>
                    </div>
                </UiCard>
                <UiCard v-if="doc.payments.length">
                    <p class="mb-2 text-sm font-semibold">{{ t('Payments') }}</p>
                    <div v-for="p in doc.payments" :key="p.id" class="flex justify-between py-1 text-sm"><span class="num text-muted">{{ p.paid_on }} <span v-if="p.reference">· {{ p.reference }}</span></span><span class="num">{{ money(p.amount) }}</span></div>
                </UiCard>
                <UiCard v-if="doc.notes"><p class="whitespace-pre-line text-sm">{{ doc.notes }}</p></UiCard>
                <UiButton v-if="doc.status === 'draft' && can('invoices.manage')" variant="ghost" class="text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
            </div>
        </div>

        <UiModal v-model="payOpen" :title="t('Record a payment')">
            <form id="pay-form" class="space-y-4" @submit.prevent="savePay">
                <UiInput v-model="pay.amount" inputmode="decimal" :label="t('Amount')" :error="pay.errors.amount" />
                <UiSelect v-model="pay.payment_method_id" :label="t('Payment method')" :options="methods.map((m) => ({ value: m.id, label: m.name }))" :error="pay.errors.payment_method_id" />
                <UiInput v-model="pay.reference" :label="t('Reference')" :placeholder="t('Transfer or cheque number')" />
                <UiInput v-model="pay.paid_on" type="date" :label="t('Date')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="payOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="pay-form" :loading="pay.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
