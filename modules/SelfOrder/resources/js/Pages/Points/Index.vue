<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ points: Array, enabled: Boolean });
const { t } = useTrans();
const open = ref(false);
const form = useForm({ name: '', kind: 'table', count: '' });
const kinds = { table: t('Table'), kiosk: t('Kiosk'), counter: t('Counter') };
const icon = { table: 'armchair', kiosk: 'tablet', counter: 'store' };

function add() {
    form.reset();
    form.name = t('Table');
    open.value = true;
}
function save() {
    form.transform((d) => ({ ...d, count: d.count || null })).post(route('admin.self-order.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
const toggle = (p) => router.put(route('admin.self-order.update', p.id), { name: p.name, is_active: !p.is_active }, { preserveScroll: true });
function newToken(p) {
    if (confirm(t('The old QR code of this table will stop working. Continue?'))) router.post(route('admin.self-order.token', p.id), {}, { preserveScroll: true });
}
function destroy(p) {
    if (confirm(t('Delete this ordering point?'))) router.delete(route('admin.self-order.destroy', p.id), { preserveScroll: true });
}
const copied = ref(null);
async function copy(p) {
    await navigator.clipboard?.writeText(p.url);
    copied.value = p.id;
    setTimeout(() => (copied.value = null), 1500);
}
</script>

<template>
    <Head :title="t('QR menu and kiosk')" />
    <AdminLayout :title="t('QR menu and kiosk')">
        <UiPageHeader :title="t('QR menu and kiosk')" :description="t('Customers scan the table’s QR code and order from their phone, or order on a kiosk screen. The order reaches the cashier and the kitchen; they pay at the counter.')">
            <Link :href="route('admin.self-order.print')" class="inline-flex h-10 items-center gap-2 rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5"><UiIcon name="printer" :size="16" /> {{ t('Print QR codes') }}</Link>
            <UiButton icon="plus" @click="add">{{ t('Add') }}</UiButton>
        </UiPageHeader>
        <p v-if="!enabled" class="mb-4 rounded-control bg-warning/10 px-4 py-3 text-sm text-warning">{{ t('Self-ordering is switched off in the settings.') }}</p>
        <UiCard :padded="false">
            <UiTable :rows="points" :columns="[{ key: 'name', label: t('Name') }, { key: 'kind', label: t('Kind') }, { key: 'link', label: t('Link') }, { key: 'actions', label: '', align: 'end' }]">
                <template #cell-name="{ row }"><span class="flex items-center gap-2 font-medium"><UiIcon :name="icon[row.kind]" :size="16" class="text-muted" /> {{ row.name }}</span></template>
                <template #cell-kind="{ row }"><UiBadge :tone="row.is_active ? 'info' : 'neutral'">{{ kinds[row.kind] }}</UiBadge></template>
                <template #cell-link="{ row }">
                    <button type="button" class="flex max-w-xs items-center gap-1 truncate text-xs text-muted hover:text-primary" dir="ltr" @click="copy(row)"><UiIcon name="copy" :size="12" /> {{ copied === row.id ? t('Copied') : row.url }}</button>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-1">
                        <a :href="row.url" target="_blank" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Open')"><UiIcon name="maximize" :size="16" /></a>
                        <Link :href="route('admin.self-order.print', { ids: [row.id] })" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Print QR codes')"><UiIcon name="printer" :size="16" /></Link>
                        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('New QR code')" @click="newToken(row)"><UiIcon name="refresh-cw" :size="16" /></button>
                        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="row.is_active ? t('Switch off') : t('Switch on')" @click="toggle(row)"><UiIcon :name="row.is_active ? 'pause' : 'play'" :size="16" /></button>
                        <button type="button" class="rounded-control p-2 text-muted hover:text-danger" :title="t('Delete')" @click="destroy(row)"><UiIcon name="trash-2" :size="16" /></button>
                    </div>
                </template>
                <template #empty><UiEmptyState icon="qr-code" :title="t('No QR codes yet')" :description="t('Add your tables at once, for example 12 tables, then print their QR codes.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="t('Add')">
            <form id="point-form" class="space-y-4" @submit.prevent="save">
                <UiSelect v-model="form.kind" :label="t('Kind')" :options="kinds" />
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiInput v-model="form.count" type="number" min="1" max="200" :label="t('How many')" :hint="t('For example 12 makes “Table 1” to “Table 12”.')" :error="form.errors.count" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="point-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
