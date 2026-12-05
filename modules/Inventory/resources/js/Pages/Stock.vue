<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ products: Object, filters: Object, location: String });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();
const q = ref(props.filters.q ?? '');
let timer;
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.stock.index'), { q: q.value }, { preserveState: true, replace: true }), 300);
});

const open = ref(false);
const mode = ref('adjust');
const product = ref(null);
const form = useForm({ counted: '', quantity: '', reason: '', reference: '' });
function edit(row, m) {
    product.value = row;
    mode.value = m;
    form.reset();
    form.clearErrors();
    form.counted = String(parseFloat(row.on_hand));
    open.value = true;
}
function save() {
    const url = mode.value === 'adjust' ? route('admin.stock.adjust', product.value.id) : route('admin.stock.receive', product.value.id);
    form.post(url, { preserveScroll: true, onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Head :title="t('Stock')" />
    <AdminLayout :title="t('Stock')">
        <UiPageHeader :title="t('Stock')" :description="`${t('Quantities on hand in')} ${location}`">
            <UiButton variant="secondary" icon="arrow-down-up" :href="route('admin.stock.moves')">{{ t('Stock moves') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <div class="border-b border-line p-4"><UiInput v-model="q" :placeholder="t('Search name, SKU or barcode')" class="max-w-sm" /></div>
            <UiTable :rows="products.data" :columns="[{ key: 'name', label: t('Product') }, { key: 'on_hand', label: t('On hand'), align: 'end' }, { key: 'value', label: t('Value'), align: 'end' }, { key: 'actions', label: '', align: 'end' }]">
                <template #cell-name="{ row }">
                    <Link :href="route('admin.stock.moves', { product: row.id })" class="font-medium hover:text-primary">{{ row.name }}</Link>
                    <span v-if="row.sku" class="num ms-2 text-xs text-muted">{{ row.sku }}</span>
                </template>
                <template #cell-on_hand="{ row }">
                    <UiBadge :tone="parseFloat(row.on_hand) < 0 ? 'danger' : parseFloat(row.on_hand) === 0 ? 'warning' : 'neutral'">{{ parseFloat(row.on_hand) }} {{ row.uom !== 'unit' ? t(row.uom) : '' }}</UiBadge>
                </template>
                <template #cell-value="{ row }"><span class="text-muted">{{ money(row.value) }}</span></template>
                <template #cell-actions="{ row }">
                    <div v-if="can('stock.adjust')" class="flex justify-end gap-1">
                        <UiButton size="sm" variant="ghost" icon="truck" @click="edit(row, 'receive')">{{ t('Receive') }}</UiButton>
                        <UiButton size="sm" variant="ghost" icon="clipboard-list" @click="edit(row, 'adjust')">{{ t('Count') }}</UiButton>
                    </div>
                </template>
                <template #empty><UiEmptyState icon="warehouse" :title="t('No stockable products')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="products.links" /></div>
        </UiCard>

        <UiModal v-model="open" :title="mode === 'adjust' ? t('Count stock') : t('Receive goods')" size="sm">
            <form id="stock-form" class="space-y-4" @submit.prevent="save">
                <p class="font-medium">{{ product?.name }}</p>
                <template v-if="mode === 'adjust'">
                    <UiInput v-model="form.counted" inputmode="decimal" :label="t('Counted quantity')" :error="form.errors.counted" required autofocus />
                    <UiInput v-model="form.reason" :label="t('Reason')" :placeholder="t('e.g. monthly count, damaged')" />
                </template>
                <template v-else>
                    <UiInput v-model="form.quantity" inputmode="decimal" :label="t('Quantity received')" :error="form.errors.quantity" required autofocus />
                    <UiInput v-model="form.reference" :label="t('Supplier invoice')" />
                </template>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="stock-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
