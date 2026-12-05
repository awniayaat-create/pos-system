<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ drivers: Array, users: Array });
const { t } = useTrans();
const { money } = useMoney();
const editing = ref(null);
const form = useForm({ name: '', phone: '', user_id: null, is_active: true });
function edit(driver = null) {
    editing.value = driver ?? {};
    form.clearErrors();
    form.defaults(driver ? { name: driver.name, phone: driver.phone ?? '', user_id: driver.user_id, is_active: driver.is_active } : { name: '', phone: '', user_id: null, is_active: true });
    form.reset();
}
function save() {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    if (editing.value?.id) form.put(route('admin.drivers.update', editing.value.id), done);
    else form.post(route('admin.drivers.store'), done);
}
</script>

<template>
    <Head :title="t('Drivers')" />
    <AdminLayout :title="t('Drivers')">
        <UiPageHeader :title="t('Drivers')" :description="t('Your own delivery drivers. Link a user with the Driver role so they can use the driver app on their phone.')">
            <UiButton icon="plus" @click="edit()">{{ t('New driver') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable
                :rows="drivers"
                :columns="[
                    { key: 'name', label: t('Driver') },
                    { key: 'today', label: t('Today') },
                    { key: 'cash', label: t('Cash with the driver'), align: 'end' },
                ]"
                @row-click="edit"
            >
                <template #cell-name="{ row }">
                    <p class="font-medium">{{ row.name }} <UiBadge v-if="!row.is_active" tone="neutral">{{ t('Off') }}</UiBadge> <UiBadge v-if="row.user_id" tone="info">{{ t('Driver app') }}</UiBadge></p>
                    <p class="num text-xs text-muted" dir="ltr">{{ row.phone }}</p>
                </template>
                <template #cell-today="{ row }"><span class="text-sm">{{ row.delivered }} {{ t('delivered') }} · {{ row.out }} {{ t('on the way') }}<template v-if="row.minutes !== null"> · ~{{ row.minutes }} {{ t('min') }}</template></span></template>
                <template #cell-cash="{ row }"><span class="num font-medium" :class="{ 'text-warning': row.cash }">{{ money(row.cash) }}</span></template>
                <template #empty><UiEmptyState icon="bike" :title="t('No drivers yet')" /></template>
            </UiTable>
        </UiCard>

        <UiModal :model-value="!!editing" :title="editing?.id ? editing.name : t('New driver')" @update:model-value="editing = null">
            <form id="driver-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiInput v-model="form.phone" type="tel" dir="ltr" :label="t('Phone')" :error="form.errors.phone" />
                <UiSelect v-model="form.user_id" :label="t('Signs in as')" :options="users.map((u) => ({ value: u.id, label: u.name }))" :placeholder="t('No driver app')" :error="form.errors.user_id" />
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="editing = null">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="driver-form" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
