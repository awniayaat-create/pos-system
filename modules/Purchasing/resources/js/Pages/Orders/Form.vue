<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { fromMajor } from '@/pos-app/engine/money';

const props = defineProps({ order: Object, lines: Array, suppliers: Array, shelves: Array, whatsapp: String, labelsUrl: String });
const { t } = useTrans();
const { money, major, currency } = useMoney();
const { can } = useCan();

const open = computed(() => ['draft', 'sent'].includes(props.order.state));
const editable = computed(() => open.value && can('purchases.manage'));
const form = useForm({
    supplier_id: props.order.supplier_id ?? props.suppliers[0]?.id ?? null,
    location_id: props.order.location_id ?? props.shelves[0]?.id ?? null,
    expected_on: props.order.expected_on ?? '',
    note: props.order.note ?? '',
    lines: props.lines.map((l) => ({ ...l })),
});

const search = ref('');
const results = ref([]);
let timer;
watch(search, (q) => {
    clearTimeout(timer);
    if (!q.trim()) return (results.value = []);
    timer = setTimeout(async () => (results.value = (await axios.get(route('admin.purchases.products'), { params: { q } })).data), 200);
});
function add(p) {
    const existing = form.lines.find((l) => l.product_id === p.id);
    if (existing) existing.quantity = String(parseFloat(existing.quantity || 0) + 1);
    else form.lines.push({ product_id: p.id, name: p.name, uom: p.uom, quantity: '1', unit_cost: major(p.cost) });
    search.value = '';
    results.value = [];
}
const lineTotal = (l) => {
    try {
        return Math.round(fromMajor(String(l.unit_cost || '0'), currency().decimals) * (parseFloat(l.quantity) || 0));
    } catch {
        return 0;
    }
};
const total = computed(() => form.lines.reduce((s, l) => s + lineTotal(l), 0));

function save() {
    props.order.id ? form.put(route('admin.purchases.update', props.order.id), { preserveScroll: true }) : form.post(route('admin.purchases.store'));
}
const sending = ref(false);
function send() {
    sending.value = true;
    router.post(route('admin.purchases.send', props.order.id), {}, { preserveScroll: true, onFinish: () => (sending.value = false) });
}
watch(() => props.whatsapp, (link) => link && window.open(link, '_blank', 'noopener'), { immediate: true });
function cancel() {
    if (confirm(t('Cancel this purchase order?'))) router.post(route('admin.purchases.cancel', props.order.id));
}

// Receiving: what actually came, line by line.
const receiving = ref(false);
const receipt = useForm({ received: {}, expiry: {}, supplier_reference: '' });
function startReceive() {
    receipt.received = Object.fromEntries(props.lines.map((l) => [l.id, l.quantity]));
    receiving.value = true;
}
function receive() {
    receipt.post(route('admin.purchases.receive', props.order.id), { preserveScroll: true, onSuccess: () => (receiving.value = false) });
}

const states = computed(() => ({ draft: [t('Draft'), 'warning'], sent: [t('Sent'), 'info'], received: [t('Received'), 'success'], cancelled: [t('Cancelled'), 'neutral'] }));
const title = computed(() => props.order.number ?? t('New purchase order'));
const dirty = computed(() => form.isDirty || !props.order.id);
</script>

<template>
    <Head :title="title" />
    <AdminLayout :title="title">
        <UiPageHeader :title="title" :description="t('What we ask the supplier for, and at what price.')">
            <Link :href="route('admin.purchases.index')" class="text-sm text-muted hover:text-ink">{{ t('Purchase orders') }}</Link>
            <UiBadge v-if="order.id" :tone="states[order.state][1]">{{ states[order.state][0] }}</UiBadge>
            <Link v-if="labelsUrl" :href="labelsUrl"><UiButton variant="secondary" size="sm"><UiIcon name="tags" class="size-4" />{{ t('Print labels') }}</UiButton></Link>
        </UiPageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <UiCard :padded="false" class="min-w-0">
                <div v-if="editable" class="relative border-b border-line p-4">
                    <UiInput v-model="search" type="search" :placeholder="t('Add a product: name, SKU or barcode')" @keydown.enter.prevent="results[0] && add(results[0])" />
                    <ul v-if="results.length" class="absolute inset-x-4 top-full z-10 max-h-72 overflow-y-auto rounded-control border border-line bg-surface shadow-pop">
                        <li v-for="p in results" :key="p.id">
                            <button type="button" class="flex w-full justify-between px-3 py-2 text-start hover:bg-ink/5" @click="add(p)">
                                <span>{{ p.name }} <span v-if="p.sku" class="num text-xs text-muted">{{ p.sku }}</span></span>
                                <span class="num text-xs text-muted">{{ money(p.cost) }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-line text-muted">
                            <tr>
                                <th class="px-4 py-2 text-start font-medium">{{ t('Product') }}</th>
                                <th class="w-28 px-2 py-2 text-end font-medium">{{ t('Quantity') }}</th>
                                <th v-if="order.state === 'received'" class="w-24 px-2 py-2 text-end font-medium">{{ t('Arrived') }}</th>
                                <th class="w-32 px-2 py-2 text-end font-medium">{{ t('Unit cost') }}</th>
                                <th class="w-32 px-2 py-2 text-end font-medium">{{ t('Total') }}</th>
                                <th class="w-10" />
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="(line, i) in form.lines" :key="line.product_id">
                                <td class="px-4 py-2">
                                    <p class="font-medium">{{ line.name }}</p>
                                    <p v-if="line.on_hand !== undefined" class="text-xs text-muted">{{ t('On hand') }}: <span class="num">{{ line.on_hand }}</span> {{ t(line.uom) }}</p>
                                    <p v-if="form.errors[`lines.${i}.quantity`]" class="text-xs text-danger">{{ form.errors[`lines.${i}.quantity`] }}</p>
                                </td>
                                <td class="px-2 py-2"><input v-model="line.quantity" :disabled="!editable" inputmode="decimal" dir="ltr" class="ui-field num h-9 text-end" /></td>
                                <td v-if="order.state === 'received'" class="num px-2 py-2 text-end">{{ lines.find((l) => l.id === line.id)?.received_quantity }}</td>
                                <td class="px-2 py-2"><input v-model="line.unit_cost" :disabled="!editable" inputmode="decimal" dir="ltr" class="ui-field num h-9 text-end" /></td>
                                <td class="num px-2 py-2 text-end">{{ money(lineTotal(line)) }}</td>
                                <td class="px-2"><button v-if="editable" type="button" class="text-muted hover:text-danger" :aria-label="t('Remove')" @click="form.lines.splice(i, 1)"><UiIcon name="x" :size="16" /></button></td>
                            </tr>
                            <tr v-if="!form.lines.length"><td colspan="6" class="px-4 py-10 text-center text-muted">{{ t('Search above to add products.') }}</td></tr>
                        </tbody>
                        <tfoot v-if="form.lines.length" class="border-t border-line">
                            <tr><td class="px-4 py-3 font-semibold">{{ t('Total') }}</td><td :colspan="order.state === 'received' ? 3 : 2" /><td class="num px-2 py-3 text-end font-semibold">{{ money(total) }}</td><td /></tr>
                        </tfoot>
                    </table>
                </div>
                <p v-for="k in ['lines', 'state', 'supplier_id']" v-show="form.errors[k]" :key="k" class="px-4 pb-4 text-sm text-danger">{{ form.errors[k] }}</p>
            </UiCard>

            <div class="space-y-4">
                <UiCard class="space-y-4">
                    <UiSelect v-model="form.supplier_id" :disabled="!editable" :label="t('Supplier')" :options="suppliers.map((s) => ({ value: s.id, label: s.name }))" :error="form.errors.supplier_id" />
                    <UiSelect v-model="form.location_id" :disabled="!editable" :label="t('Into')" :options="shelves.map((s) => ({ value: s.id, label: s.name }))" />
                    <UiInput v-model="form.expected_on" type="date" dir="ltr" :disabled="!editable" :label="t('Needed by')" :error="form.errors.expected_on" />
                    <div>
                        <label class="ui-label">{{ t('Note') }}</label>
                        <textarea v-model="form.note" :disabled="!editable" rows="2" class="ui-field" />
                    </div>
                    <div v-if="order.receipt_number" class="rounded-control bg-surface-2 p-3 text-sm">
                        <p>{{ t('Goods receipt') }}: <span class="num font-medium">{{ order.receipt_number }}</span></p>
                        <p v-if="order.bill">{{ t('Bill') }}: <Link :href="route('admin.bills.index', { state: 'all' })" class="num font-medium text-primary">{{ order.bill.number }}</Link>
                            <span v-if="order.bill.balance" class="text-muted"> · {{ t('Left to pay') }} <span class="num">{{ money(order.bill.balance) }}</span></span>
                            <UiBadge v-else tone="success" class="ms-1">{{ t('Paid') }}</UiBadge>
                        </p>
                    </div>
                </UiCard>
                <div v-if="editable" class="flex flex-col gap-2">
                    <UiButton v-if="dirty" icon="save" :loading="form.processing" :disabled="!form.lines.length" @click="save">{{ t('Save') }}</UiButton>
                    <template v-else>
                        <UiButton icon="package-check" @click="startReceive">{{ t('Goods arrived') }}</UiButton>
                        <UiButton variant="secondary" icon="send" :loading="sending" @click="send">{{ order.state === 'sent' ? t('Send again on WhatsApp') : t('Send to the supplier') }}</UiButton>
                    </template>
                    <UiButton v-if="order.id" variant="ghost" class="text-danger" @click="cancel">{{ t('Cancel order') }}</UiButton>
                </div>
            </div>
        </div>

        <UiModal v-model="receiving" :title="t('Goods arrived')" size="lg">
            <p class="mb-3 text-sm text-muted">{{ t('Count what came. Missing items stay off the bill. Add the expiry date for goods that spoil.') }}</p>
            <div class="divide-y divide-line">
                <div v-for="l in lines" :key="l.id" class="flex items-center justify-between gap-3 py-2">
                    <span class="min-w-0 truncate">{{ l.name }} <span class="text-xs text-muted">({{ t('ordered') }} <span class="num">{{ l.quantity }}</span>)</span></span>
                    <div class="flex shrink-0 gap-2">
                        <input v-model="receipt.expiry[l.id]" type="date" dir="ltr" class="ui-field num h-9 w-40" :aria-label="t('Expires')" :title="t('Expires')" />
                        <input v-model="receipt.received[l.id]" inputmode="decimal" dir="ltr" class="ui-field num h-9 w-24 text-end" :aria-label="t('Arrived')" />
                    </div>
                </div>
            </div>
            <UiInput v-model="receipt.supplier_reference" class="mt-4" :label="t('Supplier invoice')" :error="receipt.errors.supplier_reference" />
            <p v-if="receipt.errors.received || receipt.errors.state" class="mt-2 text-sm text-danger">{{ receipt.errors.received || receipt.errors.state }}</p>
            <template #footer>
                <UiButton variant="ghost" @click="receiving = false">{{ t('Back') }}</UiButton>
                <UiButton icon="package-check" :loading="receipt.processing" @click="receive">{{ t('Put on the shelf') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
