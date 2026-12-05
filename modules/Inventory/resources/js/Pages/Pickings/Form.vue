<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiIcon, UiInput, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { fromMajor } from '@/pos-app/engine/money';

const props = defineProps({ picking: Object, lines: Array, locations: Array, suppliers: Array });
const { t } = useTrans();
const { money, major, currency } = useMoney();
const { can } = useCan();

const isReceipt = computed(() => props.picking.type === 'receipt');
const editable = computed(() => props.picking.state === 'draft' && can('stock.adjust'));
const form = useForm({
    type: props.picking.type,
    supplier_id: props.picking.supplier_id ?? null,
    from_location_id: props.picking.from_location_id ?? (isReceipt.value ? null : props.locations[0]?.id),
    to_location_id: props.picking.to_location_id ?? (isReceipt.value ? props.locations[0]?.id : props.locations[1]?.id ?? null),
    reference: props.picking.reference ?? '',
    note: props.picking.note ?? '',
    lines: props.lines.map((l) => ({ ...l })),
    validate: false,
});

// Product search for new lines.
const search = ref('');
const results = ref([]);
let timer;
watch(search, (q) => {
    clearTimeout(timer);
    if (!q.trim()) return (results.value = []);
    timer = setTimeout(async () => {
        const { data } = await axios.get(route('admin.stock.products'), { params: { q } });
        results.value = data.products;
    }, 200);
});
function add(product) {
    const existing = form.lines.find((l) => l.product_id === product.id);
    if (existing) existing.quantity = String(parseFloat(existing.quantity || 0) + 1);
    else form.lines.push({ product_id: product.id, name: product.name, uom: product.uom, quantity: '1', unit_cost: major(product.cost), lot_code: '', expires_on: '' });
    search.value = '';
    results.value = [];
}
function pickFirst() {
    if (results.value.length) add(results.value[0]);
}

const total = computed(() => form.lines.reduce((s, l) => {
    try {
        return s + Math.round(fromMajor(l.unit_cost || '0', currency().decimals) * (parseFloat(l.quantity) || 0));
    } catch {
        return s;
    }
}, 0));

function save(validate = false) {
    form.validate = validate;
    if (validate && !confirm(t('Validate? Stock will move and the document cannot be changed after.'))) return;
    props.picking.id ? form.put(route('admin.pickings.update', props.picking.id), { preserveScroll: true }) : form.post(route('admin.pickings.store'), { preserveScroll: true });
}
function cancel() {
    if (confirm(t('Cancel this draft?'))) router.post(route('admin.pickings.cancel', props.picking.id));
}
const states = { draft: ['Draft', 'warning'], done: ['Done', 'success'], cancelled: ['Cancelled', 'neutral'] };
const title = computed(() => props.picking.number ?? (isReceipt.value ? t('New receipt') : t('New transfer')));
</script>

<template>
    <Head :title="title" />
    <AdminLayout :title="title">
        <UiPageHeader :title="title" :description="isReceipt ? t('Goods from a supplier') : t('Goods moved between locations')">
            <Link :href="route('admin.pickings.index', { type: picking.type })" class="text-sm text-muted hover:text-ink">{{ isReceipt ? t('Goods receipts') : t('Transfers') }}</Link>
            <UiBadge v-if="picking.id" :tone="states[picking.state][1]">{{ t(states[picking.state][0]) }}</UiBadge>
        </UiPageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <UiCard :padded="false" class="min-w-0">
                <div v-if="editable" class="relative border-b border-line p-4">
                    <UiInput v-model="search" type="search" :placeholder="t('Add a product: name, SKU or barcode')" @keydown.enter.prevent="pickFirst" />
                    <ul v-if="results.length" class="absolute inset-x-4 top-full z-10 max-h-72 overflow-y-auto rounded-control border border-line bg-surface shadow-pop">
                        <li v-for="p in results" :key="p.id">
                            <button type="button" class="flex w-full justify-between px-3 py-2 text-start hover:bg-ink/5" @click="add(p)">
                                <span>{{ p.name }} <span v-if="p.sku" class="num text-xs text-muted">{{ p.sku }}</span></span>
                                <span class="num text-xs text-muted">{{ money(p.cost) }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead class="border-b border-line text-muted">
                        <tr>
                            <th class="px-4 py-2 text-start font-medium">{{ t('Product') }}</th>
                            <th class="w-32 px-2 py-2 text-end font-medium">{{ t('Quantity') }}</th>
                            <th v-if="isReceipt" class="w-36 px-2 py-2 text-end font-medium">{{ t('Unit cost') }}</th>
                            <th v-if="isReceipt" class="w-28 px-2 py-2 text-start font-medium">{{ t('Lot') }}</th>
                            <th v-if="isReceipt" class="w-40 px-2 py-2 text-start font-medium">{{ t('Expires') }}</th>
                            <th class="w-10" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="(line, i) in form.lines" :key="line.product_id">
                            <td class="px-4 py-2">
                                <p class="font-medium">{{ line.name }}</p>
                                <p v-if="form.errors[`lines.${i}.quantity`]" class="text-xs text-danger">{{ form.errors[`lines.${i}.quantity`] }}</p>
                            </td>
                            <td class="px-2 py-2"><input v-model="line.quantity" :disabled="!editable" inputmode="decimal" class="ui-field num h-9 text-end" /></td>
                            <td v-if="isReceipt" class="px-2 py-2"><input v-model="line.unit_cost" :disabled="!editable" inputmode="decimal" class="ui-field num h-9 text-end" /></td>
                            <td v-if="isReceipt" class="px-2 py-2"><input v-model="line.lot_code" :disabled="!editable" dir="ltr" class="ui-field num h-9" /></td>
                            <td v-if="isReceipt" class="px-2 py-2"><input v-model="line.expires_on" :disabled="!editable" type="date" dir="ltr" class="ui-field num h-9" /></td>
                            <td class="px-2"><button v-if="editable" type="button" class="text-muted hover:text-danger" @click="form.lines.splice(i, 1)"><UiIcon name="x" :size="16" /></button></td>
                        </tr>
                        <tr v-if="!form.lines.length"><td colspan="6" class="px-4 py-10 text-center text-muted">{{ t('Search above to add products.') }}</td></tr>
                    </tbody>
                    <tfoot v-if="isReceipt && form.lines.length" class="border-t border-line">
                        <tr><td class="px-4 py-3 font-semibold">{{ t('Total cost') }}</td><td /><td class="num px-2 py-3 text-end font-semibold">{{ money(total) }}</td><td colspan="3" /></tr>
                    </tfoot>
                </table></div>
                <p v-if="form.errors.lines" class="px-4 pb-4 text-sm text-danger">{{ form.errors.lines }}</p>
                <p v-if="form.errors.state" class="px-4 pb-4 text-sm text-danger">{{ form.errors.state }}</p>
            </UiCard>

            <div class="space-y-4">
                <UiCard class="space-y-4">
                    <UiSelect v-if="isReceipt" v-model="form.supplier_id" :disabled="!editable" :label="t('Supplier')" :options="suppliers.map((s) => ({ value: s.id, label: s.name }))" :placeholder="t('None')" />
                    <UiSelect v-else v-model="form.from_location_id" :disabled="!editable" :label="t('From')" :options="locations.map((l) => ({ value: l.id, label: l.name }))" :error="form.errors.from_location_id" />
                    <UiSelect v-model="form.to_location_id" :disabled="!editable" :label="isReceipt ? t('Into') : t('To')" :options="locations.map((l) => ({ value: l.id, label: l.name }))" :error="form.errors.to_location_id" />
                    <UiInput v-if="isReceipt" v-model="form.reference" :disabled="!editable" :label="t('Supplier invoice')" />
                    <div>
                        <label class="ui-label">{{ t('Note') }}</label>
                        <textarea v-model="form.note" :disabled="!editable" rows="2" class="ui-field" />
                    </div>
                    <p v-if="picking.done_at" class="text-xs text-muted">{{ t('Validated') }} {{ new Date(picking.done_at).toLocaleString() }}</p>
                </UiCard>
                <div v-if="editable" class="flex flex-col gap-2">
                    <UiButton icon="check" :loading="form.processing && form.validate" :disabled="!form.lines.length" @click="save(true)">{{ t('Validate') }}</UiButton>
                    <UiButton variant="secondary" icon="save" :loading="form.processing && !form.validate" @click="save(false)">{{ t('Save draft') }}</UiButton>
                    <UiButton v-if="picking.id" variant="ghost" class="text-danger" @click="cancel">{{ t('Cancel draft') }}</UiButton>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
