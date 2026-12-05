<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ stations: Array, categories: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const blank = { name: '', category_ids: [], printer: '', is_active: true };
const form = useForm({ ...blank });
const categoryName = (id) => props.categories.find((c) => Number(c.value) === Number(id))?.label ?? `#${id}`;

function edit(s = null) {
    editing.value = s;
    form.clearErrors();
    Object.assign(form, s ? { ...blank, ...s, category_ids: (s.category_ids ?? []).map(Number), printer: s.printer ?? '' } : { ...blank });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, printer: d.printer || null }));
    editing.value ? form.put(route('admin.restaurant.stations.update', editing.value.id), opts) : form.post(route('admin.restaurant.stations.store'), opts);
}
function destroy() {
    if (confirm(t('Delete this station?'))) router.delete(route('admin.restaurant.stations.destroy', editing.value.id), { onSuccess: () => (open.value = false) });
}
function toggleCategory(id) {
    id = Number(id);
    form.category_ids = form.category_ids.includes(id) ? form.category_ids.filter((x) => x !== id) : [...form.category_ids, id];
}
</script>

<template>
    <Head :title="t('Kitchen stations')" />
    <AdminLayout :title="t('Kitchen stations')">
        <UiPageHeader :title="t('Kitchen stations')" :description="t('Where each category is prepared. A station with no categories gets everything else.')">
            <UiButton icon="plus" @click="edit()">{{ t('New station') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="stations" :columns="[{ key: 'name', label: t('Name') }, { key: 'cats', label: t('Categories') }, { key: 'printer', label: t('Printer') }, { key: 'state', label: '', align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
                <template #cell-cats="{ row }"><span class="text-muted">{{ row.category_ids?.length ? row.category_ids.map(categoryName).join('، ') : t('Everything else') }}</span></template>
                <template #cell-printer="{ row }"><span class="text-muted" dir="ltr">{{ row.printer || '—' }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Inactive') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="chef-hat" :title="t('No kitchen stations yet')" :description="t('For example Grill, Cold kitchen and Bar.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit station') : t('New station')">
            <form id="station-form" class="space-y-5" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <div>
                    <label class="ui-label">{{ t('Categories') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="c in categories" :key="c.value" type="button" class="rounded-full border px-3 py-1 text-sm" :class="form.category_ids.includes(Number(c.value)) ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="toggleCategory(c.value)">{{ c.label }}</button>
                    </div>
                    <p class="mt-1 text-xs text-muted">{{ t('None selected means everything no other station takes.') }}</p>
                </div>
                <UiInput v-model="form.printer" dir="ltr" :label="t('Printer name in the bridge')" :hint="t('For example kitchen. Leave empty to show on the kitchen screen only.')" :error="form.errors.printer" />
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="station-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
