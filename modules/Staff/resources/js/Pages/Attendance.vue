<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ entries: Array, totals: Array, users: Array, filters: Object, present: Array });
const { t } = useTrans();
const hours = (m) => `${Math.floor(m / 60)}:${String(m % 60).padStart(2, '0')}`;
const filters = reactive({ ...props.filters });
const apply = () => router.get(route('admin.staff.attendance'), { ...filters, user: filters.user || undefined }, { preserveState: true });
const userOptions = props.users.map((u) => ({ value: u.id, label: u.name }));

const open = ref(false);
const editing = ref(null);
const form = useForm({ user_id: null, clock_in_at: '', clock_out_at: '', note: '' });
const toInput = (s) => (s ? s.replace(' ', 'T') : '');
function edit(row = null) {
    editing.value = row;
    form.clearErrors();
    Object.assign(form, row
        ? { user_id: row.user_id, clock_in_at: toInput(row.clock_in_at), clock_out_at: toInput(row.clock_out_at), note: row.note ?? '' }
        : { user_id: props.users[0]?.id ?? null, clock_in_at: '', clock_out_at: '', note: '' });
    open.value = true;
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((d) => ({ ...d, clock_out_at: d.clock_out_at || null }));
    editing.value ? form.put(route('admin.staff.attendance.update', editing.value.id), opts) : form.post(route('admin.staff.attendance.store'), opts);
}
function destroy() {
    if (confirm(t('Delete this entry?'))) router.delete(route('admin.staff.attendance.destroy', editing.value.id), { onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Head :title="t('Attendance')" />
    <AdminLayout :title="t('Attendance')">
        <UiPageHeader :title="t('Attendance')" :description="t('Employees clock in and out with their PIN from the cashier screen.')">
            <UiButton icon="plus" @click="edit()">{{ t('Add an entry') }}</UiButton>
        </UiPageHeader>

        <div v-if="present.length" class="mb-6 flex flex-wrap gap-2">
            <span class="text-sm text-muted">{{ t('At work now') }}:</span>
            <UiBadge v-for="p in present" :key="p.id" tone="success">{{ p.user }} · {{ p.clock_in_at.slice(11) }}</UiBadge>
        </div>

        <UiCard class="mb-6">
            <div class="grid gap-3 sm:grid-cols-4 sm:items-end">
                <UiInput v-model="filters.from" type="date" :label="t('From')" />
                <UiInput v-model="filters.to" type="date" :label="t('To')" />
                <UiSelect v-model="filters.user" :label="t('Employee')" :options="userOptions" :placeholder="t('Everyone')" />
                <UiButton icon="search" @click="apply">{{ t('Show') }}</UiButton>
            </div>
        </UiCard>

        <UiCard v-if="totals.length" :padded="false" class="mb-6">
            <UiTable :rows="totals" row-key="user_id" :columns="[{ key: 'user', label: t('Employee') }, { key: 'days', label: t('Days'), align: 'end' }, { key: 'hours', label: t('Hours'), align: 'end' }]">
                <template #cell-days="{ row }"><span class="num">{{ row.days }}</span></template>
                <template #cell-hours="{ row }"><span class="num font-semibold">{{ hours(row.minutes) }}</span></template>
            </UiTable>
        </UiCard>

        <UiCard :padded="false">
            <UiTable clickable :rows="entries" :columns="[{ key: 'user', label: t('Employee') }, { key: 'in', label: t('Clock in') }, { key: 'out', label: t('Clock out') }, { key: 'hours', label: t('Hours'), align: 'end' }]" @row-click="edit">
                <template #cell-in="{ row }"><span class="num">{{ row.clock_in_at }}</span></template>
                <template #cell-out="{ row }"><span v-if="row.clock_out_at" class="num">{{ row.clock_out_at }}</span><UiBadge v-else tone="success">{{ t('At work') }}</UiBadge> <span v-if="row.source === 'manager'" class="text-xs text-warning">· {{ t('by a manager') }}</span></template>
                <template #cell-hours="{ row }"><span class="num">{{ hours(row.minutes) }}</span></template>
                <template #empty><UiEmptyState icon="fingerprint" :title="t('No entries in this period')" :description="t('From the cashier screen, tap the fingerprint and type your PIN.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Fix an entry') : t('Add an entry')">
            <form id="att-form" class="space-y-4" @submit.prevent="save">
                <UiSelect v-model="form.user_id" :label="t('Employee')" :options="userOptions" :error="form.errors.user_id" />
                <UiInput v-model="form.clock_in_at" type="datetime-local" :label="t('Clock in')" :error="form.errors.clock_in_at" required />
                <UiInput v-model="form.clock_out_at" type="datetime-local" :label="t('Clock out')" :error="form.errors.clock_out_at" />
                <UiInput v-model="form.note" :label="t('Note')" :error="form.errors.note" />
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="destroy">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="att-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
