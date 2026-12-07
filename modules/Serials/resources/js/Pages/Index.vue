<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ units: Array, tracked: Array, products: Array, filters: Object });
const { t } = useTrans();

const q = ref(props.filters.q ?? '');
const status = ref(props.filters.status ?? '');
const product = ref(props.filters.product ?? '');
function search() {
    router.get(route('admin.serials.index'), { q: q.value || undefined, status: status.value || undefined, product: product.value || undefined }, { preserveState: true, replace: true });
}

const statusTone = { in_stock: 'info', sold: 'success', returned: 'warning' };
const statusLabel = computed(() => ({ in_stock: t('In stock'), sold: t('Sold'), returned: t('Returned') }));

// tracked products
const trackOpen = ref(false);
const productSearch = ref('');
const track = useForm({ product_id: null, warranty_months: 12 });
const matches = computed(() => {
    const s = productSearch.value.trim().toLowerCase();
    return s ? props.products.filter((p) => p.name.toLowerCase().includes(s)).slice(0, 8) : [];
});
const nameOf = (id) => props.products.find((p) => p.id === id)?.name ?? `#${id}`;
function editTracked(row = null) {
    track.product_id = row?.product_id ?? null;
    track.warranty_months = row?.warranty_months ?? 12;
    productSearch.value = '';
    trackOpen.value = true;
}
function saveTracked() {
    track.post(route('admin.serials.products.store'), { preserveScroll: true, onSuccess: () => (trackOpen.value = false) });
}
function untrack() {
    if (confirm(t('Stop asking for serials on this product?'))) router.delete(route('admin.serials.products.destroy', track.product_id), { onSuccess: () => (trackOpen.value = false) });
}

// receive serials
const receiveOpen = ref(false);
const receive = useForm({ product_id: null, serials: '', note: '' });
const count = computed(() => receive.serials.split(/[\r\n,]+/).filter((s) => s.trim()).length);
function openReceive(row) {
    receive.reset();
    receive.product_id = row.product_id;
    receiveOpen.value = true;
}
function saveReceive() {
    receive.post(route('admin.serials.store'), { preserveScroll: true, onSuccess: () => (receiveOpen.value = false) });
}

// a unit's note
const unitOpen = ref(null);
const unit = useForm({ note: '', warranty_until: '' });
function openUnit(row) {
    unitOpen.value = row;
    unit.note = row.note ?? '';
    unit.warranty_until = row.warranty_until ?? '';
}
function saveUnit() {
    unit.put(route('admin.serials.update', unitOpen.value.id), { preserveScroll: true, onSuccess: () => (unitOpen.value = null) });
}
</script>

<template>
    <Head :title="t('Serial numbers & warranty')" />
    <AdminLayout :title="t('Serial numbers & warranty')">
        <UiPageHeader :title="t('Serial numbers & warranty')" :description="t('Phones and electronics are sold with their serial or IMEI. Look one up to see who bought it and whether it is under warranty.')">
            <UiButton icon="plus" @click="editTracked()">{{ t('Track a product') }}</UiButton>
        </UiPageHeader>

        <UiCard :padded="false" class="mb-6">
            <UiTable clickable row-key="product_id" :rows="tracked" :columns="[{ key: 'name', label: t('Product') }, { key: 'warranty_months', label: t('Warranty') }, { key: 'in_stock', label: t('In stock'), align: 'end' }, { key: 'actions', label: '', align: 'end' }]" @row-click="editTracked">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
                <template #cell-warranty_months="{ row }"><span class="num">{{ row.warranty_months ? `${row.warranty_months} ${t('months')}` : t('No warranty') }}</span></template>
                <template #cell-in_stock="{ row }"><span class="num">{{ row.in_stock }}</span></template>
                <template #cell-actions="{ row }"><UiButton size="sm" variant="secondary" icon="scan-line" @click.stop="openReceive(row)">{{ t('Receive serials') }}</UiButton></template>
                <template #empty><UiEmptyState icon="scan-line" :title="t('No tracked products')" :description="t('Choose the products sold with a serial or IMEI; the cashier is asked for it at the sale.')" /></template>
            </UiTable>
        </UiCard>

        <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="search">
            <UiInput v-model="q" class="min-w-64 flex-1" dir="ltr" :label="t('Serial, IMEI or order number')" data-test="serial-search" />
            <UiSelect v-model="status" class="w-40" :label="t('Status')" :options="[{ value: '', label: t('Everyone') }, ...Object.entries(statusLabel).map(([value, label]) => ({ value, label }))]" />
            <UiSelect v-model="product" class="w-56" :label="t('Product')" :options="[{ value: '', label: t('All products') }, ...tracked.map((p) => ({ value: p.product_id, label: p.name }))]" />
            <UiButton type="submit" icon="search">{{ t('Search') }}</UiButton>
        </form>

        <UiCard :padded="false">
            <UiTable clickable :rows="units" :columns="[{ key: 'serial', label: t('Serial or IMEI') }, { key: 'product', label: t('Product') }, { key: 'status', label: t('Status') }, { key: 'order_number', label: t('Order') }, { key: 'customer', label: t('Customer') }, { key: 'warranty_until', label: t('Warranty until') }]" @row-click="openUnit">
                <template #cell-serial="{ row }"><span class="num font-medium" dir="ltr">{{ row.serial }}</span></template>
                <template #cell-status="{ row }"><UiBadge :tone="statusTone[row.status]">{{ statusLabel[row.status] }}</UiBadge></template>
                <template #cell-order_number="{ row }"><span class="num">{{ row.order_number ?? '—' }}</span><span v-if="row.sold_at" class="num block text-xs text-muted">{{ row.sold_at }}</span></template>
                <template #cell-customer="{ row }">{{ row.customer ?? '—' }}</template>
                <template #cell-warranty_until="{ row }">
                    <span v-if="row.warranty_until" class="num inline-flex items-center gap-1" :class="row.under_warranty ? 'text-success' : 'text-muted'">
                        <UiIcon :name="row.under_warranty ? 'shield-check' : 'shield-off'" :size="14" /> {{ row.warranty_until }}
                    </span>
                    <span v-else class="text-muted">—</span>
                </template>
                <template #empty><UiEmptyState icon="search" :title="t('No serial numbers found')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="trackOpen" :title="track.product_id ? nameOf(track.product_id) : t('Track a product')">
            <form id="track-form" class="space-y-4" @submit.prevent="saveTracked">
                <div v-if="!tracked.some((p) => p.product_id === track.product_id)" class="relative">
                    <UiInput v-model="productSearch" :label="t('Product')" :placeholder="t('Search products')" :error="track.errors.product_id" />
                    <ul v-if="matches.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                        <li v-for="p in matches" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="track.product_id = p.id; productSearch = ''">{{ p.name }}</button></li>
                    </ul>
                </div>
                <UiInput v-model="track.warranty_months" type="number" min="0" max="120" :label="t('Warranty (months)')" :hint="t('0 for no warranty. The end date prints on the receipt.')" :error="track.errors.warranty_months" />
            </form>
            <template #footer>
                <UiButton v-if="tracked.some((p) => p.product_id === track.product_id)" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="untrack">{{ t('Stop tracking') }}</UiButton>
                <UiButton variant="secondary" @click="trackOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="track-form" :disabled="!track.product_id" :loading="track.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="receiveOpen" :title="receive.product_id ? nameOf(receive.product_id) : ''">
            <form id="receive-form" class="space-y-4" @submit.prevent="saveReceive">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ t('Serials, one per line') }}</span>
                    <textarea v-model="receive.serials" rows="8" dir="ltr" class="ui-field num h-auto py-2" :placeholder="t('Scan each unit; the scanner adds the line.')" />
                    <span v-if="receive.errors.serials" class="mt-1 block text-sm text-danger">{{ receive.errors.serials }}</span>
                </label>
                <UiInput v-model="receive.note" :label="t('Note')" :placeholder="t('Supplier, invoice…')" />
            </form>
            <template #footer>
                <span class="num me-auto text-sm text-muted">{{ count }}</span>
                <UiButton variant="secondary" @click="receiveOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="receive-form" :disabled="!count" :loading="receive.processing">{{ t('Add to stock') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!unitOpen" :title="unitOpen?.serial ?? ''" @update:model-value="(v) => !v && (unitOpen = null)">
            <form v-if="unitOpen" id="unit-form" class="space-y-4" @submit.prevent="saveUnit">
                <p class="text-sm text-muted">{{ unitOpen.product }} · {{ statusLabel[unitOpen.status] }}</p>
                <UiInput v-model="unit.warranty_until" type="date" :label="t('Warranty until')" :error="unit.errors.warranty_until" />
                <UiInput v-model="unit.note" :label="t('Note')" :placeholder="t('Repairs, replaced parts…')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="unitOpen = null">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="unit-form" :loading="unit.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
