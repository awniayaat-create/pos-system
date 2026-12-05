<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ products: Object, filters: Object, locations: Array, lowCount: Number, totalValue: Number });
const { t } = useTrans();
const { money, major } = useMoney();
const { can } = useCan();
const filters = reactive({ q: props.filters.q ?? '', low: props.filters.low ?? false, location: props.filters.location });
let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.stock.index'), { q: filters.q || undefined, low: filters.low ? 1 : undefined, location: filters.location }, { preserveState: true, replace: true }), 250);
});

const open = ref(false);
const mode = ref('adjust'); // adjust | receive | reorder
const product = ref(null);
const form = useForm({ counted: '', quantity: '', unit_cost: '', reason: '', reference: '', min_quantity: '', max_quantity: '', location_id: null });
function edit(row, m) {
    product.value = row;
    mode.value = m;
    form.reset();
    form.clearErrors();
    form.location_id = filters.location;
    form.counted = String(parseFloat(row.on_hand));
    form.unit_cost = major(row.cost);
    form.min_quantity = row.min ?? '';
    form.max_quantity = row.max ?? '';
    open.value = true;
}
function save() {
    const url = { adjust: 'admin.stock.adjust', receive: 'admin.stock.receive', reorder: 'admin.stock.reorder' }[mode.value];
    form.post(route(url, product.value.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
const titles = { adjust: 'Count stock', receive: 'Receive goods', reorder: 'Reorder level' };
const qty = (v) => parseFloat(v);
</script>

<template>
    <Head :title="t('Stock')" />
    <AdminLayout :title="t('Stock')">
        <UiPageHeader :title="t('Stock')" :description="t('Quantities on hand, their value, and what to order.')">
            <UiButton variant="secondary" icon="arrow-down-up" :href="route('admin.stock.moves')">{{ t('Stock moves') }}</UiButton>
            <UiButton v-if="can('stock.adjust')" icon="truck" :href="route('admin.pickings.create')">{{ t('New receipt') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Stock value')" :value="money(totalValue)" icon="boxes" tone="primary" :hint="t('At average cost')" />
            <button type="button" class="text-start" @click="filters.low = !filters.low">
                <UiStatCard :label="t('Low stock')" :value="String(lowCount)" icon="triangle-alert" :tone="lowCount ? 'danger' : 'success'" :hint="t('At or below the reorder level')" />
            </button>
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-3 border-b border-line p-4">
                <UiSelect v-if="locations.length > 1" v-model="filters.location" :options="locations.map((l) => ({ value: l.id, label: l.name }))" class="w-56" />
                <UiInput v-model="filters.q" type="search" :placeholder="t('Search name, SKU or barcode')" class="min-w-64 flex-1" :disabled="filters.low" />
                <UiToggle v-model="filters.low" :label="t('Only low stock')" />
            </div>
            <UiTable :rows="products.data" :columns="[{ key: 'name', label: t('Product') }, { key: 'on_hand', label: t('On hand'), align: 'end' }, { key: 'min', label: t('Reorder at'), align: 'end' }, { key: 'cost', label: t('Average cost'), align: 'end' }, { key: 'value', label: t('Value'), align: 'end' }, { key: 'actions', label: '', align: 'end' }]">
                <template #cell-name="{ row }">
                    <Link :href="route('admin.stock.moves', { product: row.id })" class="font-medium hover:text-primary">{{ row.name }}</Link>
                    <span v-if="row.sku" class="num ms-2 text-xs text-muted">{{ row.sku }}</span>
                </template>
                <template #cell-on_hand="{ row }">
                    <UiBadge :tone="qty(row.on_hand) < 0 ? 'danger' : row.min !== null && qty(row.on_hand) <= qty(row.min) ? 'warning' : 'neutral'">{{ qty(row.on_hand) }} {{ row.uom !== 'unit' ? t(row.uom) : '' }}</UiBadge>
                </template>
                <template #cell-min="{ row }"><span class="num text-muted">{{ row.min !== null ? qty(row.min) : '—' }}</span></template>
                <template #cell-cost="{ row }"><span class="num text-muted">{{ money(row.cost) }}</span></template>
                <template #cell-value="{ row }"><span class="num">{{ money(row.value) }}</span></template>
                <template #cell-actions="{ row }">
                    <div v-if="can('stock.adjust')" class="flex justify-end gap-1">
                        <UiButton size="sm" variant="ghost" icon="truck" :title="t('Receive')" @click="edit(row, 'receive')" />
                        <UiButton size="sm" variant="ghost" icon="clipboard-list" :title="t('Count')" @click="edit(row, 'adjust')" />
                        <UiButton size="sm" variant="ghost" icon="bell" :title="t('Reorder level')" @click="edit(row, 'reorder')" />
                    </div>
                </template>
                <template #empty><UiEmptyState icon="warehouse" :title="filters.low ? t('Nothing is low') : t('No stockable products')" /></template>
            </UiTable>
            <div v-if="products.links" class="p-4"><UiPagination :links="products.links" /></div>
        </UiCard>

        <UiModal v-model="open" :title="t(titles[mode])" size="sm">
            <form id="stock-form" class="space-y-4" @submit.prevent="save">
                <p class="font-medium">{{ product?.name }}</p>
                <template v-if="mode === 'adjust'">
                    <UiInput v-model="form.counted" inputmode="decimal" :label="t('Counted quantity')" :error="form.errors.counted" required autofocus />
                    <UiInput v-model="form.reason" :label="t('Reason')" :placeholder="t('e.g. monthly count, damaged')" />
                </template>
                <template v-else-if="mode === 'receive'">
                    <UiInput v-model="form.quantity" inputmode="decimal" :label="t('Quantity received')" :error="form.errors.quantity" required autofocus />
                    <UiInput v-model="form.unit_cost" inputmode="decimal" :label="t('Unit cost')" :error="form.errors.unit_cost" />
                    <UiInput v-model="form.reference" :label="t('Supplier invoice')" />
                </template>
                <template v-else>
                    <UiInput v-model="form.min_quantity" inputmode="decimal" :label="t('Order when stock is at or below')" :hint="t('Leave empty to remove the rule')" :error="form.errors.min_quantity" autofocus />
                    <UiInput v-model="form.max_quantity" inputmode="decimal" :label="t('Order up to')" :error="form.errors.max_quantity" />
                </template>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="stock-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
