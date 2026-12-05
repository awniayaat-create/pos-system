<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ promotions: Array, products: Array, categories: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const blank = { name: '', type: 'percent', applies_to: 'all', product_ids: [], category_ids: [], percent: '10', min_qty: '', buy_qty: 2, free_qty: 1, starts_on: '', ends_on: '', weekdays: [], time_from: '', time_to: '', is_active: true };
const form = useForm({ ...blank });
const days = computed(() => [t('Sun'), t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat')]);
const productSearch = ref('');
const productMatches = computed(() => {
    const q = productSearch.value.trim().toLowerCase();
    return q ? props.products.filter((p) => p.name.toLowerCase().includes(q) && !form.product_ids.includes(p.id)).slice(0, 8) : [];
});
const productName = (id) => props.products.find((p) => p.id === id)?.name ?? `#${id}`;

function edit(p = null) {
    editing.value = p;
    form.clearErrors();
    Object.assign(form, p ? {
        ...blank, ...p,
        percent: String(parseFloat(p.percent)), min_qty: parseFloat(p.min_qty) ? String(parseFloat(p.min_qty)) : '',
        product_ids: p.product_ids ?? [], category_ids: p.category_ids ?? [], weekdays: p.weekdays ?? [],
        starts_on: p.starts_on ?? '', ends_on: p.ends_on ?? '', time_from: p.time_from ?? '', time_to: p.time_to ?? '',
    } : { ...blank });
    open.value = true;
}
function toggleDay(d) {
    form.weekdays = form.weekdays.includes(d) ? form.weekdays.filter((x) => x !== d) : [...form.weekdays, d].sort();
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, starts_on: d.starts_on || null, ends_on: d.ends_on || null, time_from: d.time_from || null, time_to: d.time_to || null, min_qty: d.min_qty || null }));
    editing.value ? form.put(route('admin.promotions.update', editing.value.id), opts) : form.post(route('admin.promotions.store'), opts);
}
function destroy() {
    if (confirm(t('Delete this promotion?'))) router.delete(route('admin.promotions.destroy', editing.value.id), { onSuccess: () => (open.value = false) });
}
function describe(p) {
    const what = p.type === 'percent' ? `${parseFloat(p.percent)}%` : t('Buy :buy get :free free').replace(':buy', p.buy_qty).replace(':free', p.free_qty);
    const on = p.applies_to === 'all' ? t('everything') : p.applies_to === 'product' ? (p.product_ids ?? []).map(productName).join('، ') : (p.category_ids ?? []).map((id) => props.categories.find((c) => c.id === id)?.name).join('، ');
    return `${what} · ${on}`;
}
function when(p) {
    const parts = [];
    if (p.starts_on || p.ends_on) parts.push(`${p.starts_on ?? '…'} → ${p.ends_on ?? '…'}`);
    if (p.weekdays?.length) parts.push(p.weekdays.map((d) => days.value[d]).join(' '));
    if (p.time_from) parts.push(`${p.time_from}–${p.time_to}`);
    return parts.join(' · ') || t('Always');
}
</script>

<template>
    <Head :title="t('Promotions')" />
    <AdminLayout :title="t('Promotions')">
        <UiPageHeader :title="t('Promotions')" :description="t('Discounts the cashier screen applies by itself, also offline.')">
            <UiButton icon="plus" @click="edit()">{{ t('New promotion') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="promotions" :columns="[{ key: 'name', label: t('Name') }, { key: 'what', label: t('Discount') }, { key: 'when', label: t('When') }, { key: 'state', label: '', align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
                <template #cell-what="{ row }"><span class="text-muted">{{ describe(row) }}</span></template>
                <template #cell-when="{ row }"><span class="num text-muted">{{ when(row) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="ticket" :title="t('No promotions yet')" :description="t('For example 10% off drinks, or buy 2 get 1 free.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit promotion') : t('New promotion')" size="lg">
            <form id="promo-form" class="space-y-5" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiSelect v-model="form.type" :label="t('Kind')" :options="{ percent: t('Percent off'), buy_x_get_y: t('Buy X get Y free') }" />
                    <UiInput v-if="form.type === 'percent'" v-model="form.percent" inputmode="decimal" :label="t('Percent')" :error="form.errors.percent" />
                    <div v-else class="grid grid-cols-2 gap-2">
                        <UiInput v-model="form.buy_qty" type="number" min="1" :label="t('Buy')" :error="form.errors.buy_qty" />
                        <UiInput v-model="form.free_qty" type="number" min="1" :label="t('Get free')" :error="form.errors.free_qty" />
                    </div>
                </div>
                <div>
                    <UiSelect v-model="form.applies_to" :label="t('Applies to')" :options="{ all: t('Every product'), category: t('Some categories'), product: t('Some products') }" />
                    <div v-if="form.applies_to === 'category'" class="mt-2 flex flex-wrap gap-2">
                        <label v-for="c in categories" :key="c.id" class="flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1 text-sm" :class="form.category_ids.includes(c.id) ? 'border-primary bg-primary/10 text-primary' : 'border-line'">
                            <input v-model="form.category_ids" type="checkbox" :value="c.id" class="hidden" /> {{ c.name }}
                        </label>
                        <p v-if="form.errors.category_ids" class="w-full text-sm text-danger">{{ form.errors.category_ids }}</p>
                    </div>
                    <div v-if="form.applies_to === 'product'" class="mt-2 space-y-2">
                        <div class="flex flex-wrap gap-2">
                            <span v-for="id in form.product_ids" :key="id" class="flex items-center gap-1 rounded-full bg-primary/10 px-3 py-1 text-sm text-primary">
                                {{ productName(id) }} <button type="button" @click="form.product_ids = form.product_ids.filter((x) => x !== id)">×</button>
                            </span>
                        </div>
                        <div class="relative">
                            <UiInput v-model="productSearch" :placeholder="t('Add a product')" />
                            <ul v-if="productMatches.length" class="absolute inset-x-0 top-full z-10 rounded-control border border-line bg-surface shadow-pop">
                                <li v-for="p in productMatches" :key="p.id"><button type="button" class="w-full px-3 py-2 text-start hover:bg-ink/5" @click="form.product_ids.push(p.id); productSearch = ''">{{ p.name }}</button></li>
                            </ul>
                        </div>
                        <p v-if="form.errors.product_ids" class="text-sm text-danger">{{ form.errors.product_ids }}</p>
                    </div>
                </div>
                <UiInput v-if="form.type === 'percent'" v-model="form.min_qty" inputmode="decimal" :label="t('Minimum quantity per line')" :hint="t('Leave empty for any quantity')" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiInput v-model="form.starts_on" type="date" :label="t('From')" />
                    <UiInput v-model="form.ends_on" type="date" :label="t('To')" :error="form.errors.ends_on" />
                </div>
                <div>
                    <label class="ui-label">{{ t('Days') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="(d, i) in days" :key="i" type="button" class="min-h-touch min-w-12 rounded-control border px-3 text-sm" :class="form.weekdays.includes(i) ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="toggleDay(i)">{{ d }}</button>
                    </div>
                    <p class="mt-1 text-xs text-muted">{{ t('None selected means every day.') }}</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <UiInput v-model="form.time_from" type="time" :label="t('From hour')" :error="form.errors.time_from" />
                    <UiInput v-model="form.time_to" type="time" :label="t('To hour')" :error="form.errors.time_to" />
                </div>
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="promo-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
