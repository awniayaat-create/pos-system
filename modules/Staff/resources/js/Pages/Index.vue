<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ staff: Array, month: String });
const { t } = useTrans();
const { money, major } = useMoney();
const hours = (m) => `${Math.floor(m / 60)}:${String(m % 60).padStart(2, '0')}`;

const editing = ref(null);
const form = useForm({ commission_percent: '', monthly_salary: '', phone: '' });
function edit(row) {
    editing.value = row;
    form.clearErrors();
    form.commission_percent = parseFloat(row.commission_percent) ? row.commission_percent : '';
    form.monthly_salary = row.monthly_salary ? String(major(row.monthly_salary)) : '';
    form.phone = row.phone ?? '';
}
function save() {
    form.put(route('admin.staff.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
}
const changeMonth = (e) => router.get(route('admin.staff.index'), { month: e.target.value }, { preserveState: true });
</script>

<template>
    <Head :title="t('Staff')" />
    <AdminLayout :title="t('Staff')">
        <UiPageHeader :title="t('Staff')" :description="t('Hours from clocking in with the PIN, sales and commission of each employee.')">
            <input type="month" class="ui-field h-10 w-44" :value="month" @change="changeMonth" />
            <Link :href="route('admin.staff.attendance')"><UiButton variant="secondary" icon="fingerprint">{{ t('Attendance') }}</UiButton></Link>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable clickable :rows="staff" :columns="[{ key: 'name', label: t('Name') }, { key: 'hours', label: t('Hours') }, { key: 'sales', label: t('Net sales'), align: 'end' }, { key: 'commission', label: t('Commission'), align: 'end' }, { key: 'salary', label: t('Salary'), align: 'end' }]" @row-click="edit">
                <template #cell-name="{ row }">
                    <span class="font-medium">{{ row.name }}</span>
                    <UiBadge v-if="row.present" tone="success" class="ms-2">{{ t('At work') }}</UiBadge>
                    <span class="ms-2 text-xs text-muted">{{ t(row.role) }}</span>
                </template>
                <template #cell-hours="{ row }"><span class="num">{{ hours(row.minutes) }}</span> <span class="text-xs text-muted">· {{ row.days }} {{ t('days') }}</span></template>
                <template #cell-sales="{ row }"><span class="num">{{ money(row.sales) }}</span></template>
                <template #cell-commission="{ row }"><span class="num font-semibold">{{ money(row.commission) }}</span> <span v-if="parseFloat(row.commission_percent)" class="num text-xs text-muted">{{ parseFloat(row.commission_percent) }}%</span></template>
                <template #cell-salary="{ row }"><span class="num text-muted">{{ row.monthly_salary ? money(row.monthly_salary) : '—' }}</span></template>
            </UiTable>
        </UiCard>
        <p class="mt-3 text-xs text-muted">{{ t('Commission counts from when it is set, on the net of each order the employee sells (refunds take it back).') }}</p>

        <UiModal :model-value="!!editing" :title="editing?.name ?? ''" @update:model-value="editing = null">
            <form id="staff-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.commission_percent" inputmode="decimal" :label="t('Commission %')" :error="form.errors.commission_percent" />
                <UiInput v-model="form.monthly_salary" inputmode="decimal" :label="t('Monthly salary')" :error="form.errors.monthly_salary" />
                <UiInput v-model="form.phone" inputmode="tel" :label="t('Phone')" :error="form.errors.phone" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="editing = null">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="staff-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
