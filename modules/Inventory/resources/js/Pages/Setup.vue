<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ locations: Array, warehouses: Array, suppliers: Array, registers: Array });
const { t } = useTrans();

const locationOpen = ref(false);
const locationEditing = ref(null);
const location = useForm({ name: '', warehouse_id: null, warehouse_name: '', is_active: true });
function editLocation(l = null) {
    locationEditing.value = l;
    Object.assign(location, { name: l?.name ?? '', warehouse_id: l?.warehouse_id ?? props.warehouses[0]?.id ?? null, warehouse_name: '', is_active: l?.is_active ?? true });
    location.clearErrors();
    locationOpen.value = true;
}
function saveLocation() {
    const opts = { preserveScroll: true, onSuccess: () => (locationOpen.value = false) };
    locationEditing.value ? location.put(route('admin.inventory.locations.update', locationEditing.value.id), opts) : location.post(route('admin.inventory.locations.store'), opts);
}

const supplierOpen = ref(false);
const supplierEditing = ref(null);
const supplier = useForm({ name: '', phone: '', address: '', notes: '', is_active: true });
function editSupplier(s = null) {
    supplierEditing.value = s;
    Object.assign(supplier, { name: s?.name ?? '', phone: s?.phone ?? '', address: s?.address ?? '', notes: s?.notes ?? '', is_active: s?.is_active ?? true });
    supplier.clearErrors();
    supplierOpen.value = true;
}
function saveSupplier() {
    const opts = { preserveScroll: true, onSuccess: () => (supplierOpen.value = false) };
    supplierEditing.value ? supplier.put(route('admin.inventory.suppliers.update', supplierEditing.value.id), opts) : supplier.post(route('admin.inventory.suppliers.store'), opts);
}

const registerForm = useForm({ registers: Object.fromEntries(props.registers.map((r) => [r.id, r.location_id])) });
const saveRegisters = () => registerForm.put(route('admin.inventory.registers'), { preserveScroll: true });
</script>

<template>
    <Head :title="t('Warehouses & suppliers')" />
    <AdminLayout :title="t('Warehouses & suppliers')">
        <UiPageHeader :title="t('Warehouses & suppliers')" :description="t('Where stock is kept, who supplies it, and which shelf each register sells from.')" />

        <div class="grid gap-6 lg:grid-cols-2">
            <UiCard :padded="false">
                <div class="flex items-center justify-between border-b border-line p-4">
                    <h2 class="font-semibold">{{ t('Locations') }}</h2>
                    <UiButton size="sm" icon="plus" @click="editLocation()">{{ t('New location') }}</UiButton>
                </div>
                <UiTable clickable :rows="locations" :columns="[{ key: 'name', label: t('Name') }, { key: 'warehouse', label: t('Warehouse') }]" @row-click="editLocation">
                    <template #cell-name="{ row }">{{ row.name }} <UiBadge v-if="!row.is_active" class="ms-1">{{ t('Inactive') }}</UiBadge></template>
                    <template #cell-warehouse="{ row }"><span class="text-muted">{{ row.warehouse?.name }}</span></template>
                </UiTable>
            </UiCard>

            <UiCard :padded="false">
                <div class="flex items-center justify-between border-b border-line p-4">
                    <h2 class="font-semibold">{{ t('Registers') }}</h2>
                    <UiButton size="sm" icon="save" :loading="registerForm.processing" @click="saveRegisters">{{ t('Save') }}</UiButton>
                </div>
                <div class="divide-y divide-line">
                    <div v-for="r in registers" :key="r.id" class="flex items-center justify-between gap-4 px-4 py-3">
                        <span class="font-medium">{{ r.name }}</span>
                        <UiSelect v-model="registerForm.registers[r.id]" :options="locations.filter((l) => l.is_active).map((l) => ({ value: l.id, label: l.name }))" class="w-56" />
                    </div>
                    <p v-if="!registers.length" class="p-4 text-sm text-muted">{{ t('No registers yet') }}</p>
                </div>
            </UiCard>

            <UiCard :padded="false" class="lg:col-span-2">
                <div class="flex items-center justify-between border-b border-line p-4">
                    <h2 class="font-semibold">{{ t('Suppliers') }}</h2>
                    <UiButton size="sm" icon="plus" @click="editSupplier()">{{ t('New supplier') }}</UiButton>
                </div>
                <UiTable clickable :rows="suppliers" :columns="[{ key: 'name', label: t('Name') }, { key: 'phone', label: t('Phone') }, { key: 'address', label: t('Address') }]" @row-click="editSupplier">
                    <template #cell-name="{ row }">{{ row.name }} <UiBadge v-if="!row.is_active" class="ms-1">{{ t('Inactive') }}</UiBadge></template>
                    <template #cell-phone="{ row }"><span class="num text-muted" dir="ltr">{{ row.phone ?? '—' }}</span></template>
                    <template #cell-address="{ row }"><span class="text-muted">{{ row.address ?? '—' }}</span></template>
                </UiTable>
            </UiCard>
        </div>

        <UiModal v-model="locationOpen" :title="locationEditing ? t('Edit location') : t('New location')" size="sm">
            <form id="location-form" class="space-y-4" @submit.prevent="saveLocation">
                <UiInput v-model="location.name" :label="t('Name')" :error="location.errors.name" required />
                <template v-if="!locationEditing">
                    <UiSelect v-model="location.warehouse_id" :label="t('Warehouse')" :options="warehouses.map((w) => ({ value: w.id, label: w.name }))" :placeholder="t('New warehouse')" />
                    <UiInput v-if="!location.warehouse_id" v-model="location.warehouse_name" :label="t('New warehouse name')" />
                </template>
                <UiToggle v-else v-model="location.is_active" :label="t('Active')" />
                <p v-if="location.errors.is_active" class="text-sm text-danger">{{ location.errors.is_active }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="locationOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="location-form" :loading="location.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="supplierOpen" :title="supplierEditing ? t('Edit supplier') : t('New supplier')">
            <form id="supplier-form" class="space-y-4" @submit.prevent="saveSupplier">
                <UiInput v-model="supplier.name" :label="t('Name')" :error="supplier.errors.name" required />
                <UiInput v-model="supplier.phone" :label="t('Phone')" dir="ltr" />
                <UiInput v-model="supplier.address" :label="t('Address')" />
                <div>
                    <label class="ui-label">{{ t('Notes') }}</label>
                    <textarea v-model="supplier.notes" rows="2" class="ui-field" />
                </div>
                <UiToggle v-model="supplier.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="supplierOpen = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="supplier-form" :loading="supplier.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
