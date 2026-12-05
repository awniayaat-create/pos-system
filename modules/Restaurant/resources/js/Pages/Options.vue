<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { fromMajor } from '@/pos-app/engine/money';

const props = defineProps({ groups: Array, products: Array });
const { t } = useTrans();
const { money, major, currency } = useMoney();
const open = ref(false);
const editing = ref(null);
const blank = () => ({ name: '', min_choices: 0, max_choices: 1, options: [{ id: null, name: '', price: '0' }], product_ids: [] });
const form = useForm(blank());
const search = ref('');
const matches = computed(() => {
    const q = search.value.trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q) && !form.product_ids.includes(p.id)).slice(0, 8) : [];
});
const productName = (id) => props.products.find((p) => p.id === id)?.name ?? `#${id}`;

function edit(g = null) {
    editing.value = g;
    form.clearErrors();
    Object.assign(form, g ? {
        name: g.name, min_choices: g.min_choices, max_choices: g.max_choices,
        options: g.options.map((o) => ({ id: o.id, name: o.name, price: String(major(o.price)) })),
        product_ids: g.products.map((p) => p.id),
    } : blank());
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, options: d.options.filter((o) => o.name.trim()).map((o) => ({ ...o, price: Math.round(fromMajor(o.price || '0', currency().decimals)) })) }));
    editing.value ? form.put(route('admin.restaurant.options.update', editing.value.id), opts) : form.post(route('admin.restaurant.options.store'), opts);
}
function destroy() {
    if (confirm(t('Delete this option group?'))) router.delete(route('admin.restaurant.options.destroy', editing.value.id), { onSuccess: () => (open.value = false) });
}
function rule(g) {
    if (g.min_choices === 1 && g.max_choices === 1) return t('Pick one');
    if (g.min_choices === 0 && g.max_choices === 0) return t('Any number');
    if (g.min_choices === 0) return t('Up to :n').replace(':n', g.max_choices);
    return `${g.min_choices}–${g.max_choices || '∞'}`;
}
</script>

<template>
    <Head :title="t('Product options')" />
    <AdminLayout :title="t('Product options')">
        <UiPageHeader :title="t('Product options')" :description="t('Choices asked when a product is added, like size, doneness or extras. An option can add to the price.')">
            <UiButton icon="plus" @click="edit()">{{ t('New option group') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="groups" :columns="[{ key: 'name', label: t('Name') }, { key: 'rule', label: t('Choices') }, { key: 'options', label: t('Options') }, { key: 'products', label: t('Products'), align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
                <template #cell-rule="{ row }"><span class="text-muted">{{ rule(row) }}</span></template>
                <template #cell-options="{ row }">
                    <span class="text-muted">{{ row.options.map((o) => (o.price ? `${o.name} (+${money(o.price)})` : o.name)).join('، ') }}</span>
                </template>
                <template #cell-products="{ row }"><span class="num">{{ row.products.length }}</span></template>
                <template #empty><UiEmptyState icon="list-plus" :title="t('No option groups yet')" :description="t('For example Size: small, large (+1,000).')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit option group') : t('New option group')" size="lg">
            <form id="group-form" class="space-y-5" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiInput v-model.number="form.min_choices" type="number" min="0" :label="t('Minimum choices')" :hint="t('1 or more makes the choice required')" :error="form.errors.min_choices" />
                    <UiInput v-model.number="form.max_choices" type="number" min="0" :label="t('Maximum choices')" :hint="t('0 means no limit')" :error="form.errors.max_choices" />
                </div>
                <div>
                    <label class="ui-label">{{ t('Options') }}</label>
                    <div class="space-y-2">
                        <div v-for="(o, i) in form.options" :key="i" class="flex items-start gap-2">
                            <UiInput v-model="o.name" class="flex-1" :placeholder="t('Name')" :error="form.errors[`options.${i}.name`]" />
                            <UiInput v-model="o.price" class="w-32" inputmode="decimal" :placeholder="t('Extra price')" />
                            <UiButton type="button" variant="ghost" icon="x" :aria-label="t('Remove')" :disabled="form.options.length === 1" @click="form.options.splice(i, 1)" />
                        </div>
                    </div>
                    <UiButton type="button" variant="ghost" size="sm" icon="plus" class="mt-2" @click="form.options.push({ id: null, name: '', price: '0' })">{{ t('Add option') }}</UiButton>
                    <p v-if="form.errors.options" class="text-sm text-danger">{{ form.errors.options }}</p>
                </div>
                <div class="space-y-2">
                    <label class="ui-label">{{ t('Asked for these products') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <span v-for="id in form.product_ids" :key="id" class="flex items-center gap-1 rounded-full bg-primary/10 px-3 py-1 text-sm text-primary">
                            {{ productName(id) }} <button type="button" @click="form.product_ids = form.product_ids.filter((x) => x !== id)">×</button>
                        </span>
                    </div>
                    <div class="relative">
                        <UiInput v-model="search" :placeholder="t('Add a product')" />
                        <ul v-if="matches.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                            <li v-for="p in matches" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="form.product_ids.push(p.id); search = ''">{{ p.name }}</button></li>
                        </ul>
                    </div>
                </div>
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="group-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
