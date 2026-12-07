<script setup>
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiPageHeader, UiPagination, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ products: Object, categories: Array, filters: Object });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();

const filters = reactive({ q: props.filters.q ?? '', category: props.filters.category ?? null, status: props.filters.status ?? null });
let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.products.index'), filters, { preserveState: true, replace: true }), 300);
});
const open = (row) => can('products.edit') && router.visit(route('admin.products.edit', row.id));
// Price labels (the Labels module, when it is on): this page's products, or one product.
const labels = () => can('labels.print') && route().has('admin.labels.index');
const labelsFor = (rows) => route('admin.labels.index', { products: rows.map((r) => `${r.id}:1`).join(',') });
const typeLabel = { stockable: 'Stockable', consumable: 'Consumable', service: 'Service' };
</script>

<template>
    <Head :title="t('Products')" />
    <AdminLayout :title="t('Products')">
        <UiPageHeader :title="t('Products')" :description="t('Everything you sell, with prices, barcodes and taxes.')">
            <UiButton v-if="labels() && products.data.length" variant="secondary" icon="tags" :href="labelsFor(products.data.filter((r) => r.type !== 'service'))">{{ t('Print labels') }}</UiButton>
            <UiButton v-if="can('products.edit')" icon="plus" :href="route('admin.products.create')">{{ t('New product') }}</UiButton>
        </UiPageHeader>

        <UiCard :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3">
                <UiInput v-model="filters.q" :placeholder="t('Search name, SKU or barcode')" />
                <UiSelect v-model="filters.category" :options="categories.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('All categories')" />
                <UiSelect v-model="filters.status" :options="{ active: t('Active'), inactive: t('Inactive'), sold_out: t('Sold out') }" :placeholder="t('All')" />
            </div>
            <UiTable
                :clickable="can('products.edit')"
                :rows="products.data"
                :columns="[
                    { key: 'name', label: t('Product') },
                    { key: 'category', label: t('Category') },
                    { key: 'type', label: t('Type') },
                    { key: 'cost', label: t('Cost'), align: 'end' },
                    { key: 'price', label: t('Price'), align: 'end' },
                ]"
                @row-click="open"
            >
                <template #cell-name="{ row }">
                    <div class="flex items-center gap-3">
                        <img v-if="row.image" :src="row.image" class="h-10 w-10 rounded-control object-cover" alt="" />
                        <span v-else class="flex h-10 w-10 items-center justify-center rounded-control bg-surface-2 text-muted"><UiIcon name="package" /></span>
                        <div>
                            <p class="font-medium">{{ row.name }} <UiBadge v-if="!row.is_active" tone="neutral">{{ t('Inactive') }}</UiBadge> <UiBadge v-if="!row.available" tone="danger">{{ t('Sold out') }}</UiBadge></p>
                            <p class="num text-xs text-muted">{{ row.barcode ?? row.sku ?? '' }}</p>
                        </div>
                    </div>
                </template>
                <template #cell-category="{ row }"><span class="text-muted">{{ row.category ?? '—' }}</span></template>
                <template #cell-type="{ row }"><UiBadge>{{ t(typeLabel[row.type]) }}</UiBadge></template>
                <template #cell-cost="{ row }"><span class="text-muted">{{ money(row.cost) }}</span></template>
                <template #cell-price="{ row }">
                    <div class="flex items-center justify-end gap-2">
                        <span class="font-medium">{{ money(row.price) }}</span>
                        <UiButton v-if="labels() && row.type !== 'service'" size="sm" variant="ghost" icon="tags" :title="t('Print labels')" :href="labelsFor([row])" @click.stop />
                        <UiButton
                            v-if="can('products.availability')"
                            size="sm"
                            :variant="row.available ? 'ghost' : 'secondary'"
                            :icon="row.available ? 'ban' : 'rotate-ccw'"
                            :title="row.available ? t('Mark sold out') : t('Back on sale')"
                            @click.stop="router.post(route('products.availability', row.id), { available: !row.available }, { preserveScroll: true })"
                        />
                    </div>
                </template>
                <template #empty>
                    <UiEmptyState icon="package" :title="t('No products found')" :description="t('Add your first product to start selling.')">
                        <UiButton v-if="can('products.edit')" icon="plus" :href="route('admin.products.create')">{{ t('New product') }}</UiButton>
                    </UiEmptyState>
                </template>
            </UiTable>
            <div class="p-4"><UiPagination :links="products.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
