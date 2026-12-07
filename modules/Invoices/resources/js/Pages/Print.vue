<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { UiButton } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { qrSvg } from '@modules/Receipts/resources/js/qr';

/** An A4 quotation or tax invoice, printed from the browser (or saved as PDF). */
const props = defineProps({ doc: Object, company: Object, zatca: String });
const { t } = useTrans();
const { money } = useMoney();
const isQuote = props.doc.kind === 'quote';
const heading = computed(() => (isQuote ? t('Quotation') : props.doc.tax ? t('Tax invoice') : t('Invoice')));
const qr = computed(() => (props.zatca ? qrSvg(props.zatca) : null));
const print = () => window.print();
</script>

<template>
    <Head :title="`${heading} ${doc.number ?? ''}`" />
    <div class="min-h-screen bg-white text-black">
        <div class="mx-auto flex max-w-3xl justify-end gap-2 p-4 print:hidden">
            <UiButton variant="secondary" :href="route('admin.invoices.show', doc.id)">{{ t('Back') }}</UiButton>
            <UiButton icon="printer" @click="print">{{ t('Print') }}</UiButton>
        </div>
        <div class="mx-auto max-w-3xl p-8 print:p-0">
            <div class="mb-8 flex items-start justify-between gap-6 border-b-2 border-black pb-4">
                <div>
                    <p class="text-2xl font-bold">{{ company.name }}</p>
                    <p v-if="company.address" class="text-sm">{{ company.address }}</p>
                    <p v-if="company.phone" class="text-sm" dir="ltr">{{ company.phone }}</p>
                    <p v-if="company.tax_id" class="text-sm">{{ t('Tax no.') }} <span dir="ltr">{{ company.tax_id }}</span></p>
                </div>
                <div class="text-end">
                    <p class="text-2xl font-bold">{{ heading }}</p>
                    <p class="num text-lg">{{ doc.number ?? t('Draft') }}</p>
                    <p class="num text-sm">{{ t('Date') }}: {{ doc.issue_date }}</p>
                    <p v-if="doc.due_date" class="num text-sm">{{ isQuote ? t('Valid until') : t('Due date') }}: {{ doc.due_date }}</p>
                </div>
            </div>
            <div class="mb-6">
                <p class="text-sm text-gray-600">{{ t('Bill to') }}</p>
                <p class="text-lg font-semibold">{{ doc.customer?.name }}</p>
                <p v-if="doc.customer?.phone" class="text-sm" dir="ltr">{{ doc.customer.phone }}</p>
            </div>
            <table class="mb-6 w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-gray-100">
                        <th class="border border-gray-300 px-2 py-2 text-start">#</th>
                        <th class="border border-gray-300 px-2 py-2 text-start">{{ t('Description') }}</th>
                        <th class="border border-gray-300 px-2 py-2 text-end">{{ t('Qty') }}</th>
                        <th class="border border-gray-300 px-2 py-2 text-end">{{ t('Price') }}</th>
                        <th class="border border-gray-300 px-2 py-2 text-end">{{ t('Disc. %') }}</th>
                        <th class="border border-gray-300 px-2 py-2 text-end">{{ t('Tax %') }}</th>
                        <th class="border border-gray-300 px-2 py-2 text-end">{{ t('Total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(l, i) in doc.lines" :key="i">
                        <td class="num border border-gray-300 px-2 py-1">{{ i + 1 }}</td>
                        <td class="border border-gray-300 px-2 py-1">{{ l.description }}</td>
                        <td class="num border border-gray-300 px-2 py-1 text-end">{{ l.quantity }}</td>
                        <td class="num border border-gray-300 px-2 py-1 text-end">{{ money(l.unit_price) }}</td>
                        <td class="num border border-gray-300 px-2 py-1 text-end">{{ parseFloat(l.discount_percent) || '' }}</td>
                        <td class="num border border-gray-300 px-2 py-1 text-end">{{ parseFloat(l.tax_percent) || '' }}</td>
                        <td class="num border border-gray-300 px-2 py-1 text-end">{{ money(l.total) }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="flex items-start justify-between gap-6">
                <div class="w-36" v-html="qr" />
                <table class="w-72 text-sm">
                    <tr><td class="py-1">{{ t('Subtotal') }}</td><td class="num py-1 text-end">{{ money(doc.subtotal) }}</td></tr>
                    <tr v-if="doc.tax"><td class="py-1">{{ t('Taxes') }}</td><td class="num py-1 text-end">{{ money(doc.tax) }}</td></tr>
                    <tr class="border-t-2 border-black text-lg font-bold"><td class="py-2">{{ t('Total') }}</td><td class="num py-2 text-end">{{ money(doc.total) }}</td></tr>
                    <tr v-if="!isQuote && doc.paid"><td class="py-1">{{ t('Paid') }}</td><td class="num py-1 text-end">{{ money(doc.paid) }}</td></tr>
                    <tr v-if="!isQuote && doc.paid"><td class="py-1 font-semibold">{{ t('Left to pay') }}</td><td class="num py-1 text-end font-semibold">{{ money(doc.balance) }}</td></tr>
                </table>
            </div>
            <p v-if="doc.notes" class="mt-8 whitespace-pre-line border-t border-gray-300 pt-4 text-sm">{{ doc.notes }}</p>
        </div>
    </div>
</template>
