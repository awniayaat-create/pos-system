<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ taxes: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const form = useForm({ name: '', type: 'percent', amount: '', price_include: false, sequence: 0, is_active: true });

function edit(tax = null) {
    editing.value = tax;
    form.clearErrors();
    Object.assign(form, { name: tax?.name ?? '', type: tax?.type ?? 'percent', amount: tax ? String(parseFloat(tax.amount)) : '', price_include: tax?.price_include ?? false, sequence: tax?.sequence ?? 0, is_active: tax?.is_active ?? true });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.taxes.update', editing.value.id), opts) : form.post(route('admin.taxes.store'), opts);
}
</script>

<template>
    <Head :title="t('Taxes')" />
    <AdminLayout :title="t('Taxes')">
        <UiPageHeader :title="t('Taxes')" :description="t('Percentages can be included in the price or added on top.')">
            <UiButton icon="plus" @click="edit()">{{ t('New tax') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="taxes" :columns="[{ key: 'name', label: t('Name') }, { key: 'amount', label: t('Amount'), align: 'end' }, { key: 'price_include', label: t('In price') }, { key: 'is_active', label: t('Status') }]" @row-click="edit">
                <template #cell-amount="{ row }">{{ parseFloat(row.amount) }}{{ row.type === 'percent' ? '%' : '' }}</template>
                <template #cell-price_include="{ row }"><UiBadge :tone="row.price_include ? 'info' : 'neutral'">{{ row.price_include ? t('Included') : t('Added') }}</UiBadge></template>
                <template #cell-is_active="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="percent" :title="t('No taxes')" :description="t('Leave empty if your prices carry no tax.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit tax') : t('New tax')">
            <form id="tax-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <div class="grid grid-cols-2 gap-4">
                    <UiSelect v-model="form.type" :label="t('Type')" :options="{ percent: t('Percentage'), fixed: t('Fixed amount per unit') }" />
                    <UiInput v-model="form.amount" inputmode="decimal" :label="t('Amount')" :error="form.errors.amount" required />
                </div>
                <UiToggle v-if="form.type === 'percent'" v-model="form.price_include" :label="t('Included in the price')" :description="t('The shelf price already contains this tax.')" />
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="tax-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
