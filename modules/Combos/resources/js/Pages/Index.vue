<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ combos: Array, products: Array });
const { t } = useTrans();
const { money, major } = useMoney();
const product = (id) => props.products.find((p) => p.id === id);
const productName = (id) => product(id)?.name ?? `#${id}`;

const open = ref(false);
const editing = ref(null); // combo product id
const comboSearch = ref('');
const form = useForm({ groups: [] });
const searches = ref([]);

const comboMatches = computed(() => {
    const q = comboSearch.value.trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q)).slice(0, 8) : [];
});
const itemMatches = (g) => {
    const q = (searches.value[g] ?? '').trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q) && p.id !== editing.value).slice(0, 8) : [];
};

function edit(combo = null) {
    editing.value = combo?.product_id ?? null;
    comboSearch.value = '';
    form.clearErrors();
    form.groups = combo
        ? combo.groups.map((g) => ({ name: g.name, items: g.items.map((i) => ({ product_id: i.product_id, extra_price: i.extra_price ? String(major(i.extra_price)) : '' })) }))
        : [{ name: t('Main'), items: [] }, { name: t('Side'), items: [] }, { name: t('Drink'), items: [] }];
    searches.value = form.groups.map(() => '');
    open.value = true;
}
function addItem(g, p) {
    form.groups[g].items.push({ product_id: p.id, extra_price: '' });
    searches.value[g] = '';
}
function addGroup() {
    form.groups.push({ name: '', items: [] });
    searches.value.push('');
}
function save() {
    form.transform((d) => ({ groups: d.groups.map((g) => ({ name: g.name, items: g.items.map((i) => ({ product_id: i.product_id, extra_price: i.extra_price || 0 })) })) }));
    form.put(route('admin.combos.update', editing.value), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
function destroy() {
    if (confirm(t('Delete this combo?'))) router.delete(route('admin.combos.destroy', editing.value), { onSuccess: () => (open.value = false) });
}
const describe = (c) => c.groups.map((g) => `${g.name} (${g.items.length})`).join(' + ');
</script>

<template>
    <Head :title="t('Combos')" />
    <AdminLayout :title="t('Combos')">
        <UiPageHeader :title="t('Combos')" :description="t('A meal at one price: the customer picks one item from each group, and each item leaves stock and goes to the kitchen.')">
            <UiButton icon="plus" @click="edit()">{{ t('New combo') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable row-key="product_id" :rows="combos" :columns="[{ key: 'name', label: t('Combo') }, { key: 'groups', label: t('Groups') }, { key: 'price', label: t('Price'), align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }"><span class="font-medium">{{ productName(row.product_id) }}</span></template>
                <template #cell-groups="{ row }"><span class="text-muted">{{ describe(row) }}</span></template>
                <template #cell-price="{ row }"><span class="num">{{ money(product(row.product_id)?.price ?? 0) }}</span></template>
                <template #empty><UiEmptyState icon="sandwich" :title="t('No combos yet')" :description="t('Make a product such as “Shawarma meal” in the catalog, then give it groups here.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? productName(editing) : t('New combo')" size="lg">
            <form id="combo-form" class="space-y-5" @submit.prevent="save">
                <div v-if="!editing" class="relative">
                    <UiInput v-model="comboSearch" :label="t('Combo product')" :hint="t('The product the cashier taps; its price is the combo’s price.')" :placeholder="t('Search products')" />
                    <ul v-if="comboMatches.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                        <li v-for="p in comboMatches" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="editing = p.id; comboSearch = ''">{{ p.name }} <span class="num text-muted">{{ money(p.price) }}</span></button></li>
                    </ul>
                </div>
                <div v-for="(group, g) in form.groups" :key="g" class="space-y-2 rounded-control border border-line p-3">
                    <div class="flex items-center gap-2">
                        <UiInput v-model="group.name" class="flex-1" :placeholder="t('Group name')" :error="form.errors[`groups.${g}.name`]" />
                        <button type="button" class="rounded-control p-2 text-muted hover:text-danger" @click="form.groups.splice(g, 1); searches.splice(g, 1)"><UiIcon name="trash-2" /></button>
                    </div>
                    <div v-for="(item, i) in group.items" :key="i" class="flex items-center gap-2 ps-2">
                        <span class="flex-1 text-sm">{{ productName(item.product_id) }}</span>
                        <UiInput v-model="item.extra_price" class="w-32" inputmode="decimal" :placeholder="t('+ extra')" />
                        <button type="button" class="rounded-control p-1 text-muted hover:text-danger" @click="group.items.splice(i, 1)"><UiIcon name="x" :size="16" /></button>
                    </div>
                    <div class="relative">
                        <UiInput v-model="searches[g]" :placeholder="t('Add a product')" :error="form.errors[`groups.${g}.items`]" />
                        <ul v-if="itemMatches(g).length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                            <li v-for="p in itemMatches(g)" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="addItem(g, p)">{{ p.name }}</button></li>
                        </ul>
                    </div>
                </div>
                <UiButton variant="secondary" icon="plus" @click="addGroup">{{ t('Add a group') }}</UiButton>
                <p v-if="form.errors.groups" class="text-sm text-danger">{{ form.errors.groups }}</p>
            </form>
            <template #footer>
                <UiButton v-if="editing && combos.some((c) => c.product_id === editing)" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="combo-form" :disabled="!editing" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
