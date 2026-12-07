<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ pricelists: Array, orderTypes: Array, products: Array, categories: Array });
const { t } = useTrans();
const { money, major } = useMoney();

// ---- price lists ----
const listOpen = ref(false);
const editingList = ref(null);
const listForm = useForm({ name: '', is_default: false, is_active: true, items: [], customer_ids: [] });
const listCustomers = ref([]); // [{id, name}] shown as chips
const productName = (id) => props.products.find((p) => p.id === id)?.name ?? `#${id}`;
const categoryOptions = computed(() => props.categories.map((c) => ({ value: c.id, label: c.name })));

function editList(list = null) {
    editingList.value = list;
    listForm.clearErrors();
    listForm.name = list?.name ?? '';
    listForm.is_default = list?.is_default ?? false;
    listForm.is_active = list?.is_active ?? true;
    listForm.items = (list?.items ?? []).map((i) => ({
        applies_to: i.product_id ? 'product' : i.category_id ? 'category' : 'all',
        product_id: i.product_id, category_id: i.category_id,
        min_quantity: parseFloat(i.min_quantity) ? String(parseFloat(i.min_quantity)) : '',
        type: i.type, price: i.type === 'fixed' ? String(major(i.fixed_price)) : '', percent: i.type === 'percent' ? String(parseFloat(i.percent)) : '',
        search: '',
    }));
    listCustomers.value = [...(list?.customers ?? [])];
    listOpen.value = true;
}
function addRule() {
    listForm.items.push({ applies_to: 'product', product_id: null, category_id: null, min_quantity: '', type: 'fixed', price: '', percent: '', search: '' });
}
const matches = (rule) => {
    const q = rule.search.trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q)).slice(0, 8) : [];
};
function pickProduct(rule, p) {
    rule.product_id = p.id;
    rule.search = '';
    if (rule.type === 'fixed' && !rule.price) rule.price = String(major(p.price));
}
function saveList() {
    const opts = { preserveScroll: true, onSuccess: () => (listOpen.value = false) };
    listForm.transform((d) => ({
        ...d,
        customer_ids: listCustomers.value.map((c) => c.id),
        items: d.items.map(({ search, ...i }) => ({ ...i, min_quantity: i.min_quantity || null, price: i.type === 'fixed' ? i.price : null, percent: i.type === 'percent' ? i.percent : null })),
    }));
    editingList.value ? listForm.put(route('admin.pricelists.update', editingList.value.id), opts) : listForm.post(route('admin.pricelists.store'), opts);
}
function deleteList() {
    if (confirm(t('Delete this price list?'))) router.delete(route('admin.pricelists.destroy', editingList.value.id), { onSuccess: () => (listOpen.value = false) });
}
function describeRule(i) {
    const on = i.product_id ? productName(i.product_id) : i.category_id ? props.categories.find((c) => c.id === i.category_id)?.name : t('Every product');
    const what = i.type === 'fixed' ? money(i.fixed_price) : parseFloat(i.percent) >= 0 ? `−${parseFloat(i.percent)}%` : `+${-parseFloat(i.percent)}%`;
    const from = parseFloat(i.min_quantity) ? ` (${t('from')} ${parseFloat(i.min_quantity)})` : '';
    return `${on}: ${what}${from}`;
}

// customers on a list
const customerSearch = ref('');
const customerResults = ref([]);
let searchTimer;
function searchCustomers() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(async () => {
        if (!customerSearch.value.trim()) return (customerResults.value = []);
        const { data } = await axios.get(route('admin.pricelists.customers'), { params: { q: customerSearch.value } });
        customerResults.value = data.customers.filter((c) => !listCustomers.value.some((x) => x.id === c.id));
    }, 250);
}
function addCustomer(c) {
    listCustomers.value.push({ id: c.id, name: c.name });
    customerSearch.value = '';
    customerResults.value = [];
}

// ---- order types ----
const typeOpen = ref(false);
const editingType = ref(null);
const typeForm = useForm({ name: '', icon: 'utensils', service_percent: '', pricelist_id: null, sort: 0, is_default: false, is_active: true });
const icons = { utensils: 'utensils', 'shopping-bag': 'shopping-bag', bike: 'bike', car: 'car', phone: 'phone', store: 'store' };
const listOptions = computed(() => props.pricelists.map((p) => ({ value: p.id, label: p.name })));
function editType(type = null) {
    editingType.value = type;
    typeForm.clearErrors();
    Object.assign(typeForm, type
        ? { name: type.name, icon: type.icon ?? 'utensils', service_percent: parseFloat(type.service_percent) ? String(parseFloat(type.service_percent)) : '', pricelist_id: type.pricelist_id, sort: type.sort, is_default: type.is_default, is_active: type.is_active }
        : { name: '', icon: 'utensils', service_percent: '', pricelist_id: null, sort: props.orderTypes.length, is_default: !props.orderTypes.length, is_active: true });
    typeOpen.value = true;
}
function saveType() {
    const opts = { preserveScroll: true, onSuccess: () => (typeOpen.value = false) };
    typeForm.transform((d) => ({ ...d, service_percent: d.service_percent || 0 }));
    editingType.value ? typeForm.put(route('admin.order-types.update', editingType.value.id), opts) : typeForm.post(route('admin.order-types.store'), opts);
}
function deleteType() {
    if (confirm(t('Delete this order type?'))) router.delete(route('admin.order-types.destroy', editingType.value.id), { onSuccess: () => (typeOpen.value = false) });
}
const listName = (id) => props.pricelists.find((p) => p.id === id)?.name;
</script>

<template>
    <Head :title="t('Price lists')" />
    <AdminLayout :title="t('Price lists')">
        <UiPageHeader :title="t('Price lists')" :description="t('Retail and wholesale prices, prices for delivery apps, and prices for chosen customers.')">
            <UiButton icon="plus" @click="editList()">{{ t('New price list') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="pricelists" :columns="[{ key: 'name', label: t('Name') }, { key: 'rules', label: t('Rules') }, { key: 'customers', label: t('Customers') }, { key: 'state', label: '', align: 'end' }]" @row-click="editList">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span> <UiBadge v-if="row.is_default" tone="info">{{ t('Default') }}</UiBadge></template>
                <template #cell-rules="{ row }"><span class="text-muted">{{ row.items.slice(0, 3).map(describeRule).join(' · ') }}<template v-if="row.items.length > 3"> · +{{ row.items.length - 3 }}</template></span></template>
                <template #cell-customers="{ row }"><span class="num text-muted">{{ row.customers.length || '—' }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="tags" :title="t('No price lists yet')" :description="t('For example a wholesale list: carton prices from 12 pieces.')" /></template>
            </UiTable>
        </UiCard>

        <UiPageHeader class="mt-8" :title="t('Order types')" :description="t('Dine-in, takeaway and delivery: each with its own price list and service charge.')">
            <UiButton icon="plus" variant="secondary" @click="editType()">{{ t('New order type') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="orderTypes" :columns="[{ key: 'name', label: t('Name') }, { key: 'service', label: t('Service charge') }, { key: 'list', label: t('Price list') }, { key: 'state', label: '', align: 'end' }]" @row-click="editType">
                <template #cell-name="{ row }"><span class="flex items-center gap-2 font-medium"><UiIcon :name="row.icon ?? 'utensils'" :size="16" class="text-muted" /> {{ row.name }} <UiBadge v-if="row.is_default" tone="info">{{ t('Default') }}</UiBadge></span></template>
                <template #cell-service="{ row }"><span class="num">{{ parseFloat(row.service_percent) ? `${parseFloat(row.service_percent)}%` : '—' }}</span></template>
                <template #cell-list="{ row }"><span class="text-muted">{{ listName(row.pricelist_id) ?? '—' }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="utensils" :title="t('No order types yet')" :description="t('For example dine-in with 10% service, and takeaway without.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="listOpen" :title="editingList ? t('Edit price list') : t('New price list')" size="lg">
            <form id="list-form" class="space-y-5" @submit.prevent="saveList">
                <UiInput v-model="listForm.name" :label="t('Name')" :error="listForm.errors.name" :placeholder="t('Wholesale')" required />
                <div class="flex flex-wrap gap-6">
                    <UiToggle v-model="listForm.is_default" :label="t('Default price list')" />
                    <UiToggle v-model="listForm.is_active" :label="t('Active')" />
                </div>

                <div>
                    <label class="ui-label">{{ t('Rules') }}</label>
                    <p class="mb-2 text-xs text-muted">{{ t('A product rule wins over a category rule; a higher minimum quantity wins over a lower one.') }}</p>
                    <div v-for="(rule, i) in listForm.items" :key="i" class="mb-3 space-y-2 rounded-control border border-line p-3">
                        <div class="grid gap-2 sm:grid-cols-[10rem_1fr_auto]">
                            <UiSelect v-model="rule.applies_to" :options="{ product: t('A product'), category: t('A category'), all: t('Every product') }" />
                            <div v-if="rule.applies_to === 'product'" class="relative">
                                <UiInput v-model="rule.search" :placeholder="rule.product_id ? productName(rule.product_id) : t('Add a product')" :error="listForm.errors[`items.${i}.product_id`]" />
                                <ul v-if="matches(rule).length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                                    <li v-for="p in matches(rule)" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="pickProduct(rule, p)">{{ p.name }} <span class="num text-muted">{{ money(p.price) }}</span></button></li>
                                </ul>
                            </div>
                            <UiSelect v-else-if="rule.applies_to === 'category'" v-model="rule.category_id" :options="categoryOptions" :placeholder="t('Choose')" :error="listForm.errors[`items.${i}.category_id`]" />
                            <span v-else />
                            <button type="button" class="rounded-control p-2 text-muted hover:text-danger" @click="listForm.items.splice(i, 1)"><UiIcon name="trash-2" /></button>
                        </div>
                        <div class="grid gap-2 sm:grid-cols-3">
                            <UiSelect v-model="rule.type" :options="{ fixed: t('Fixed price'), percent: t('Percent of the price') }" />
                            <UiInput v-if="rule.type === 'fixed'" v-model="rule.price" inputmode="decimal" :placeholder="t('Price')" :error="listForm.errors[`items.${i}.price`]" />
                            <UiInput v-else v-model="rule.percent" inputmode="decimal" :placeholder="t('Discount %, or −10 to add 10%')" :error="listForm.errors[`items.${i}.percent`]" />
                            <UiInput v-model="rule.min_quantity" inputmode="decimal" :placeholder="t('From quantity')" />
                        </div>
                    </div>
                    <UiButton variant="secondary" icon="plus" @click="addRule">{{ t('Add a rule') }}</UiButton>
                </div>

                <div>
                    <label class="ui-label">{{ t('Customers on this list') }}</label>
                    <div class="mb-2 flex flex-wrap gap-2">
                        <span v-for="c in listCustomers" :key="c.id" class="flex items-center gap-1 rounded-full bg-primary/10 px-3 py-1 text-sm text-primary">
                            {{ c.name }} <button type="button" @click="listCustomers = listCustomers.filter((x) => x.id !== c.id)">×</button>
                        </span>
                    </div>
                    <div class="relative">
                        <UiInput v-model="customerSearch" :placeholder="t('Search a customer by name or phone')" @input="searchCustomers" />
                        <ul v-if="customerResults.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                            <li v-for="c in customerResults" :key="c.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="addCustomer(c)">{{ c.name }} <span class="num text-muted">{{ c.phone }}</span></button></li>
                        </ul>
                    </div>
                </div>
            </form>
            <template #footer>
                <UiButton v-if="editingList" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="deleteList">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="listOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="list-form" :loading="listForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="typeOpen" :title="editingType ? t('Edit order type') : t('New order type')">
            <form id="type-form" class="space-y-4" @submit.prevent="saveType">
                <UiInput v-model="typeForm.name" :label="t('Name')" :error="typeForm.errors.name" :placeholder="t('Dine-in')" required />
                <div>
                    <label class="ui-label">{{ t('Icon') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="(icon, key) in icons" :key="key" type="button" class="flex h-11 w-11 items-center justify-center rounded-control border" :class="typeForm.icon === key ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="typeForm.icon = key"><UiIcon :name="icon" /></button>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiInput v-model="typeForm.service_percent" inputmode="decimal" :label="t('Service charge %')" :hint="t('Added to the bill, for example 10 for dine-in')" :error="typeForm.errors.service_percent" />
                    <UiSelect v-model="typeForm.pricelist_id" :label="t('Price list')" :options="listOptions" :placeholder="t('Catalog prices')" />
                </div>
                <div class="flex flex-wrap gap-6">
                    <UiToggle v-model="typeForm.is_default" :label="t('Default for new orders')" />
                    <UiToggle v-model="typeForm.is_active" :label="t('Active')" />
                </div>
            </form>
            <template #footer>
                <UiButton v-if="editingType" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="deleteType">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="typeOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="type-form" :loading="typeForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
