<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** Food cost: each dish's cost from its recipe against its price. Editing a recipe shows the cost as you type. */
const props = defineProps({ rows: Array, target: Number, canManage: Boolean });
const { t } = useTrans();
const { money } = useMoney();

const avg = computed(() => {
    const priced = props.rows.filter((r) => r.food_cost !== null);
    return priced.length ? Math.round((priced.reduce((s, r) => s + r.food_cost, 0) / priced.length) * 10) / 10 : null;
});
const over = computed(() => props.rows.filter((r) => r.over).length);

// ---- product search (dish or ingredient) ----
function useSearch() {
    const q = ref('');
    const hits = ref([]);
    let timer;
    watch(q, (v) => {
        clearTimeout(timer);
        if (!v) return (hits.value = []);
        timer = setTimeout(async () => (hits.value = (await axios.get(route('admin.recipes.products'), { params: { q: v } })).data), 250);
    });
    return { q, hits };
}
const dishSearch = useSearch();
const ingredientSearch = useSearch();

// ---- editor ----
const editing = ref(null); // { product, yield, note, lines }
const errors = ref({});
const saving = ref(false);
async function open(productId) {
    const { data } = await axios.get(route('admin.recipes.show', productId));
    editing.value = data;
    errors.value = {};
    dishSearch.q.value = '';
}
function addIngredient(p) {
    if (!editing.value.lines.some((l) => l.component_id === p.id)) editing.value.lines.push({ component_id: p.id, name: p.name, uom: p.uom, cost: p.cost, quantity: '', waste_percent: '0' });
    ingredientSearch.q.value = '';
}
const lineCost = (l) => (parseFloat(l.quantity) || 0) * (1 + (parseFloat(l.waste_percent) || 0) / 100) * l.cost;
const unitCost = computed(() => (editing.value ? Math.round(editing.value.lines.reduce((s, l) => s + lineCost(l), 0) / (parseFloat(editing.value.yield) || 1)) : 0));
const unitFoodCost = computed(() => (editing.value?.product.price ? Math.round((unitCost.value * 1000) / editing.value.product.price) / 10 : null));
function save() {
    saving.value = true;
    router.put(route('admin.recipes.store', editing.value.product.id), {
        yield: editing.value.yield, note: editing.value.note,
        lines: editing.value.lines.map((l) => ({ component_id: l.component_id, quantity: l.quantity, waste_percent: l.waste_percent || 0 })),
    }, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: (e) => (errors.value = e),
        onFinish: () => (saving.value = false),
    });
}
function remove() {
    router.delete(route('admin.recipes.destroy', editing.value.product.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
const unitLabel = (uom) => t(uom);
</script>

<template>
    <Head :title="t('Recipes & food cost')" />
    <AdminLayout :title="t('Recipes & food cost')">
        <UiPageHeader :title="t('Recipes & food cost')" :description="t('Selling a dish with a recipe takes its ingredients off the shelf, and its cost follows what you paid for them.')">
            <div v-if="canManage" class="relative w-72">
                <UiInput v-model="dishSearch.q.value" type="search" :placeholder="t('Recipe for a product…')" />
                <ul v-if="dishSearch.hits.value.length" class="absolute inset-x-0 top-full z-10 mt-1 max-h-72 overflow-y-auto rounded-control border border-line bg-surface shadow-card">
                    <li v-for="p in dishSearch.hits.value" :key="p.id">
                        <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-ink/5" @click="open(p.id)">
                            <span class="flex-1">{{ p.name }}</span><span class="num text-muted">{{ money(p.price) }}</span>
                        </button>
                    </li>
                </ul>
            </div>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Dishes with a recipe')" :value="String(rows.length)" icon="chef-hat" />
            <UiStatCard :label="t('Average food cost')" :value="avg === null ? '—' : `${avg}%`" icon="percent" :tone="avg !== null && avg > target ? 'warning' : 'success'" :hint="t('Target: :n% or less', { n: target })" />
            <UiStatCard :label="t('Above the target')" :value="String(over)" icon="triangle-alert" :tone="over ? 'danger' : 'success'" />
        </div>

        <UiCard :padded="false">
            <UiTable
                :rows="rows"
                :columns="[
                    { key: 'name', label: t('Product') },
                    { key: 'price', label: t('Price'), align: 'end' },
                    { key: 'cost', label: t('Cost'), align: 'end' },
                    { key: 'margin', label: t('Margin'), align: 'end' },
                    { key: 'food_cost', label: t('Food cost'), align: 'end' },
                ]"
                @row-click="(r) => open(r.product_id)"
            >
                <template #cell-name="{ row }"><p class="font-medium">{{ row.name }}</p><p class="text-xs text-muted">{{ t(':n ingredients', { n: row.lines }) }}<template v-if="row.yield !== '1'"> · {{ t('makes :n', { n: row.yield }) }} {{ unitLabel(row.uom) }}</template></p></template>
                <template #cell-price="{ row }"><span class="num">{{ row.price ? money(row.price) : '—' }}</span></template>
                <template #cell-cost="{ row }"><span class="num">{{ money(row.cost) }}</span></template>
                <template #cell-margin="{ row }"><span class="num font-medium">{{ row.price ? money(row.margin) : '—' }}</span></template>
                <template #cell-food_cost="{ row }"><UiBadge v-if="row.food_cost !== null" :tone="row.over ? 'danger' : 'success'">{{ row.food_cost }}%</UiBadge><span v-else class="text-muted">—</span></template>
                <template #empty><UiEmptyState icon="chef-hat" :title="t('No recipes yet')" :description="t('Search for a dish above and list what goes into it.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal :model-value="!!editing" :title="editing?.product.name ?? ''" size="xl" @update:model-value="editing = null">
            <template v-if="editing">
                <div class="mb-4 grid gap-3 sm:grid-cols-[10rem_1fr]">
                    <UiInput v-model="editing.yield" inputmode="decimal" dir="ltr" :label="t('Makes')" :error="errors.yield" />
                    <UiInput v-model="editing.note" :label="t('Note')" :placeholder="t('Method, portion…')" />
                </div>
                <p class="mb-2 text-sm text-muted">{{ t('Quantities are in each ingredient\'s own unit, for the whole recipe. Waste is what is bought but not served (peel, bones).') }}</p>
                <table class="w-full text-sm">
                    <thead><tr class="text-muted"><th class="py-1 text-start font-medium">{{ t('Ingredient') }}</th><th class="w-28 py-1 text-start font-medium">{{ t('Quantity') }}</th><th class="w-24 py-1 text-start font-medium">{{ t('Waste %') }}</th><th class="w-28 py-1 text-end font-medium">{{ t('Cost') }}</th><th class="w-10" /></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="(l, i) in editing.lines" :key="l.component_id">
                            <td class="py-2">{{ l.name }} <span class="text-xs text-muted">({{ unitLabel(l.uom) }})</span></td>
                            <td class="py-2 pe-2"><input v-model="l.quantity" inputmode="decimal" dir="ltr" class="ui-field py-1" /></td>
                            <td class="py-2 pe-2"><input v-model="l.waste_percent" inputmode="decimal" dir="ltr" class="ui-field py-1" /></td>
                            <td class="num py-2 text-end">{{ money(Math.round(lineCost(l))) }}</td>
                            <td class="py-2 text-end"><button type="button" class="rounded-control p-1 text-muted hover:text-danger" :aria-label="t('Remove')" @click="editing.lines.splice(i, 1)"><UiIcon name="trash-2" :size="16" /></button></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="errors.lines" class="mt-1 text-sm text-danger">{{ errors.lines }}</p>
                <div class="relative mt-3 w-full sm:w-80">
                    <UiInput v-model="ingredientSearch.q.value" type="search" :placeholder="t('Add an ingredient…')" />
                    <ul v-if="ingredientSearch.hits.value.length" class="absolute inset-x-0 top-full z-10 mt-1 max-h-60 overflow-y-auto rounded-control border border-line bg-surface shadow-card">
                        <li v-for="p in ingredientSearch.hits.value.filter((x) => x.id !== editing.product.id)" :key="p.id">
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-ink/5" @click="addIngredient(p)">
                                <span class="flex-1">{{ p.name }}</span><span class="num text-muted">{{ money(p.cost) }} / {{ unitLabel(p.uom) }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-6 rounded-control bg-surface-2 p-3">
                    <div><p class="text-xs text-muted">{{ t('Cost of one') }}</p><p class="num text-lg font-semibold">{{ money(unitCost) }}</p></div>
                    <div v-if="editing.product.price"><p class="text-xs text-muted">{{ t('Price') }}</p><p class="num text-lg font-semibold">{{ money(editing.product.price) }}</p></div>
                    <div v-if="unitFoodCost !== null"><p class="text-xs text-muted">{{ t('Food cost') }}</p><p class="num text-lg font-semibold" :class="unitFoodCost > target ? 'text-danger' : 'text-success'">{{ unitFoodCost }}%</p></div>
                </div>
            </template>
            <template #footer>
                <UiButton v-if="canManage && editing?.lines.length" variant="ghost" icon="trash-2" class="me-auto text-danger" @click="remove">{{ t('Remove recipe') }}</UiButton>
                <UiButton variant="ghost" @click="editing = null">{{ t('Cancel') }}</UiButton>
                <UiButton v-if="canManage" icon="save" :loading="saving" :disabled="!editing?.lines.length" @click="save">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
