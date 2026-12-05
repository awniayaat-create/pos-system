<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ categories: Array });
const { t } = useTrans();
const open = ref(false);
const editing = ref(null);
const form = useForm({ name: '', name_alt: '', parent_id: null, color: '#4f46e5', sort: 0, pos_visible: true });

function edit(c = null) {
    editing.value = c;
    form.clearErrors();
    Object.assign(form, { name: c?.name ?? '', name_alt: c?.name_alt ?? '', parent_id: c?.parent_id ?? null, color: c?.color ?? '#4f46e5', sort: c?.sort ?? 0, pos_visible: c?.pos_visible ?? true });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.categories.update', editing.value.id), opts) : form.post(route('admin.categories.store'), opts);
}
function destroy() {
    router.delete(route('admin.categories.destroy', editing.value.id), { onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Head :title="t('Categories')" />
    <AdminLayout :title="t('Categories')">
        <UiPageHeader :title="t('Categories')" :description="t('Group products into the tabs of the cashier screen.')">
            <UiButton icon="plus" @click="edit()">{{ t('New category') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="categories" :columns="[{ key: 'name', label: t('Name') }, { key: 'parent', label: t('Parent') }, { key: 'products_count', label: t('Products'), align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }">
                    <div class="flex items-center gap-3">
                        <span class="h-4 w-4 rounded-full" :style="{ background: row.color ?? '#94a3b8' }" />
                        <span class="font-medium">{{ row.name }}</span>
                        <span v-if="row.name_alt" class="text-muted">· {{ row.name_alt }}</span>
                        <UiBadge v-if="!row.pos_visible">{{ t('Hidden') }}</UiBadge>
                    </div>
                </template>
                <template #cell-parent="{ row }"><span class="text-muted">{{ row.parent?.name ?? '—' }}</span></template>
                <template #empty><UiEmptyState icon="folder-tree" :title="t('No categories yet')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit category') : t('New category')">
            <form id="cat-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiInput v-model="form.name_alt" :label="t('Name in the other language')" />
                <UiSelect v-model="form.parent_id" :label="t('Parent')" :options="categories.filter((c) => c.id !== editing?.id).map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('None')" />
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="ui-label">{{ t('Colour') }}</label>
                        <input v-model="form.color" type="color" class="h-10 w-full cursor-pointer rounded-control border border-line bg-surface" />
                    </div>
                    <UiInput v-model="form.sort" type="number" min="0" :label="t('Order')" />
                </div>
                <UiToggle v-model="form.pos_visible" :label="t('Show on the cashier screen')" />
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="cat-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
