<script setup>
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiIcon, UiInput, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ doc: Object, products: Array });
const { t } = useTrans();
const { money, major } = useMoney();
const isQuote = props.doc.kind === 'quote';

const line = (l = {}) => ({ product_id: l.product_id ?? null, description: l.description ?? '', quantity: l.quantity ?? '1', unit_price: l.unit_price != null ? String(major(l.unit_price)) : '', discount_percent: l.discount_percent ?? '0', tax_percent: l.tax_percent ?? '0' });
const form = useForm({
    kind: props.doc.kind,
    customer_id: props.doc.customer?.id ?? null,
    issue_date: props.doc.issue_date,
    due_date: props.doc.due_date ?? '',
    notes: props.doc.notes ?? '',
    lines: props.doc.lines.length ? props.doc.lines.map(line) : [line()],
});

// customer search
const customer = ref(props.doc.customer);
const customerQuery = ref('');
const customerHits = ref([]);
let timer;
watch(customerQuery, (q) => {
    clearTimeout(timer);
    if (!q.trim()) return (customerHits.value = []);
    timer = setTimeout(async () => (customerHits.value = (await axios.get(route('admin.invoices.customers'), { params: { q } })).data), 250);
});
function pickCustomer(c) {
    customer.value = c;
    form.customer_id = c.id;
    customerQuery.value = '';
    customerHits.value = [];
}

// product search per line
const searches = ref({});
const hits = (i) => {
    const q = (searches.value[i] ?? '').trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q) || (p.sku ?? '').toLowerCase() === q).slice(0, 8) : [];
};
function pickProduct(i, p) {
    Object.assign(form.lines[i], { product_id: p.id, description: p.name, unit_price: String(major(p.price)), tax_percent: String(p.tax_percent || 0) });
    searches.value[i] = '';
}

const n = (v) => parseFloat(v) || 0;
const lineTotal = (l) => {
    const gross = n(l.quantity) * n(l.unit_price);
    const sub = gross - (gross * n(l.discount_percent)) / 100;
    return sub + (sub * n(l.tax_percent)) / 100;
};
const total = computed(() => form.lines.reduce((s, l) => s + lineTotal(l), 0));
const save = () => (props.doc.id ? form.put(route('admin.invoices.update', props.doc.id)) : form.post(route('admin.invoices.store')));
const title = props.doc.id ? (isQuote ? t('Edit quotation') : t('Edit invoice')) : isQuote ? t('New quotation') : t('New invoice');
</script>

<template>
    <Head :title="title" />
    <AdminLayout :title="title">
        <UiPageHeader :title="title" />
        <form class="space-y-6" @submit.prevent="save">
            <UiCard>
                <div class="grid gap-4 md:grid-cols-3">
                    <div class="relative">
                        <p class="mb-1 text-sm font-medium">{{ t('Customer') }}</p>
                        <div v-if="customer" class="flex h-10 items-center gap-2 rounded-control border border-line px-3">
                            <UiIcon name="user-round" :size="16" class="text-muted" /><span class="flex-1">{{ customer.name }}</span>
                            <button type="button" class="text-muted hover:text-danger" @click="customer = null; form.customer_id = null"><UiIcon name="x" :size="16" /></button>
                        </div>
                        <UiInput v-else v-model="customerQuery" :placeholder="t('Search by name or phone')" :error="form.errors.customer_id" />
                        <ul v-if="customerHits.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                            <li v-for="c in customerHits" :key="c.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="pickCustomer(c)">{{ c.name }} <span class="num text-muted">{{ c.phone }}</span></button></li>
                        </ul>
                    </div>
                    <UiInput v-model="form.issue_date" type="date" :label="t('Date')" :error="form.errors.issue_date" />
                    <UiInput v-model="form.due_date" type="date" :label="isQuote ? t('Valid until') : t('Due date')" :error="form.errors.due_date" />
                </div>
            </UiCard>

            <UiCard :padded="false">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-line text-muted">
                            <th class="px-3 py-3 text-start font-medium">{{ t('Description') }}</th>
                            <th class="w-24 px-2 py-3 text-start font-medium">{{ t('Qty') }}</th>
                            <th class="w-32 px-2 py-3 text-start font-medium">{{ t('Price') }}</th>
                            <th class="w-20 px-2 py-3 text-start font-medium">{{ t('Disc. %') }}</th>
                            <th class="w-20 px-2 py-3 text-start font-medium">{{ t('Tax %') }}</th>
                            <th class="w-32 px-3 py-3 text-end font-medium">{{ t('Total') }}</th>
                            <th class="w-10" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(l, i) in form.lines" :key="i" class="border-b border-line/60 align-top">
                            <td class="relative px-3 py-2">
                                <UiInput v-if="!l.product_id && !l.description" v-model="searches[i]" :placeholder="t('Search products or type a description')" @keydown.enter.prevent="l.description = searches[i]; searches[i] = ''" />
                                <UiInput v-else v-model="l.description" :error="form.errors[`lines.${i}.description`]" />
                                <ul v-if="hits(i).length" class="absolute inset-x-3 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                                    <li v-for="p in hits(i)" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="pickProduct(i, p)">{{ p.name }} <span class="num text-muted">{{ money(p.price) }}</span></button></li>
                                </ul>
                            </td>
                            <td class="px-2 py-2"><UiInput v-model="l.quantity" inputmode="decimal" :error="form.errors[`lines.${i}.quantity`]" /></td>
                            <td class="px-2 py-2"><UiInput v-model="l.unit_price" inputmode="decimal" :error="form.errors[`lines.${i}.unit_price`]" /></td>
                            <td class="px-2 py-2"><UiInput v-model="l.discount_percent" inputmode="decimal" /></td>
                            <td class="px-2 py-2"><UiInput v-model="l.tax_percent" inputmode="decimal" /></td>
                            <td class="num px-3 py-4 text-end">{{ lineTotal(l).toLocaleString('en', { maximumFractionDigits: 2 }) }}</td>
                            <td class="py-3"><button type="button" class="rounded-control p-1 text-muted hover:text-danger" :disabled="form.lines.length === 1" @click="form.lines.splice(i, 1)"><UiIcon name="x" :size="16" /></button></td>
                        </tr>
                    </tbody>
                </table>
                <div class="flex items-center gap-3 p-3">
                    <UiButton variant="secondary" icon="plus" @click="form.lines.push(line())">{{ t('Add a line') }}</UiButton>
                    <p v-if="form.errors.lines" class="text-sm text-danger">{{ form.errors.lines }}</p>
                    <span class="num ms-auto text-lg font-bold">{{ t('Total') }} {{ total.toLocaleString('en', { maximumFractionDigits: 2 }) }}</span>
                </div>
            </UiCard>

            <UiCard>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ t('Notes') }}</span>
                    <textarea v-model="form.notes" rows="3" class="ui-field h-auto py-2" :placeholder="t('Payment terms, delivery, bank account…')" />
                </label>
            </UiCard>

            <div class="flex justify-end gap-2">
                <UiButton variant="secondary" :href="doc.id ? route('admin.invoices.show', doc.id) : route('admin.invoices.index', { kind: doc.kind })">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" :loading="form.processing">{{ t('Save') }}</UiButton>
            </div>
        </form>
    </AdminLayout>
</template>
