<script setup>
import { ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiPageHeader, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** The central kitchen: make batches from their recipes, and write off what is thrown away. */
const props = defineProps({ producible: Array, shelves: Array, batches: Array, waste30: Number, made30: Number });
const { t } = useTrans();
const { money } = useMoney();
const when = (iso) => new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'short', timeStyle: 'short' });

const make = useForm({ product_id: props.producible[0]?.id ?? null, quantity: '', location_id: props.shelves[0]?.id ?? null });
const waste = useForm({ product_id: null, quantity: '', location_id: props.shelves[0]?.id ?? null, reason: '' });
const wasteName = ref('');
const q = ref('');
const hits = ref([]);
let timer;
watch(q, (v) => {
    clearTimeout(timer);
    if (!v) return (hits.value = []);
    timer = setTimeout(async () => (hits.value = (await axios.get(route('admin.recipes.products'), { params: { q: v } })).data), 250);
});
function pickWaste(p) {
    waste.product_id = p.id;
    wasteName.value = p.name;
    q.value = '';
}
</script>

<template>
    <Head :title="t('Production & waste')" />
    <AdminLayout :title="t('Production & waste')">
        <UiPageHeader :title="t('Production & waste')" :description="t('Make sauces, dough and prepared meat ahead from their recipes: the ingredients leave the shelf and the batch arrives at its real cost. Send batches to branches with a transfer.')" />

        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Made in 30 days')" :value="money(made30)" icon="flask-conical" />
            <UiStatCard :label="t('Thrown away in 30 days')" :value="money(waste30)" icon="trash-2" :tone="waste30 ? 'danger' : 'success'" />
        </div>

        <div class="mb-6 grid gap-4 lg:grid-cols-2">
            <UiCard>
                <h2 class="mb-3 font-semibold">{{ t('Make a batch') }}</h2>
                <UiEmptyState v-if="!producible.length" icon="flask-conical" :title="t('Nothing to make yet')" :description="t('Give a product that keeps stock a recipe first.')" />
                <form v-else class="grid gap-3 sm:grid-cols-2" @submit.prevent="make.post(route('admin.production.store'), { preserveScroll: true, onSuccess: () => make.reset('quantity') })">
                    <UiSelect v-model="make.product_id" class="sm:col-span-2" :label="t('Product')" :options="producible.map((p) => ({ value: p.id, label: `${p.name} (${t(p.uom)})` }))" :error="make.errors.product_id" />
                    <UiInput v-model="make.quantity" inputmode="decimal" dir="ltr" :label="t('Quantity')" :error="make.errors.quantity" required />
                    <UiSelect v-model="make.location_id" :label="t('Shelf')" :options="shelves.map((s) => ({ value: s.id, label: s.name }))" />
                    <UiButton type="submit" icon="flask-conical" class="sm:col-span-2" :loading="make.processing">{{ t('Make') }}</UiButton>
                </form>
            </UiCard>
            <UiCard>
                <h2 class="mb-3 font-semibold">{{ t('Throw away') }}</h2>
                <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="waste.post(route('admin.production.waste'), { preserveScroll: true, onSuccess: () => { waste.reset('quantity', 'reason', 'product_id'); wasteName = ''; } })">
                    <div class="relative sm:col-span-2">
                        <UiInput v-model="q" type="search" :label="t('Product')" :placeholder="wasteName || t('Search products')" :error="waste.errors.product_id" />
                        <ul v-if="hits.length" class="absolute inset-x-0 top-full z-10 mt-1 max-h-60 overflow-y-auto rounded-control border border-line bg-surface shadow-card">
                            <li v-for="p in hits" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start text-sm hover:bg-ink/5" @click="pickWaste(p)">{{ p.name }}</button></li>
                        </ul>
                    </div>
                    <UiInput v-model="waste.quantity" inputmode="decimal" dir="ltr" :label="t('Quantity')" :error="waste.errors.quantity" required />
                    <UiSelect v-model="waste.location_id" :label="t('Shelf')" :options="shelves.map((s) => ({ value: s.id, label: s.name }))" />
                    <UiInput v-model="waste.reason" class="sm:col-span-2" :label="t('Reason')" :placeholder="t('Spoiled, burnt, dropped…')" :error="waste.errors.reason" required />
                    <UiButton type="submit" variant="danger" icon="trash-2" class="sm:col-span-2" :disabled="!waste.product_id" :loading="waste.processing">{{ t('Record waste') }}</UiButton>
                </form>
            </UiCard>
        </div>

        <UiCard :padded="false">
            <UiTable
                :rows="batches"
                :columns="[
                    { key: 'kind', label: t('Kind') },
                    { key: 'name', label: t('Product') },
                    { key: 'quantity', label: t('Quantity'), align: 'end' },
                    { key: 'cost', label: t('Value'), align: 'end' },
                    { key: 'at', label: t('When') },
                ]"
            >
                <template #cell-kind="{ row }"><UiBadge :tone="row.kind === 'waste' ? 'danger' : 'success'">{{ row.kind === 'waste' ? t('Waste') : t('Batch') }}</UiBadge></template>
                <template #cell-name="{ row }"><p class="font-medium">{{ row.name }}</p><p v-if="row.reason" class="text-xs text-muted">{{ row.reason }}</p></template>
                <template #cell-quantity="{ row }"><span class="num">{{ row.quantity }} {{ t(row.uom) }}</span></template>
                <template #cell-cost="{ row }"><span class="num">{{ money(row.cost) }}</span></template>
                <template #cell-at="{ row }"><span class="num text-sm text-muted">{{ when(row.at) }}</span> <span class="text-xs text-muted">{{ row.user }}</span></template>
                <template #empty><UiEmptyState icon="flask-conical" :title="t('No batches yet')" /></template>
            </UiTable>
        </UiCard>
    </AdminLayout>
</template>
