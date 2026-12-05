<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ users: Object, roles: Array, filters: Object });
const { t } = useTrans();

const search = ref(props.filters.q ?? '');
let timer;
watch(search, (q) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.users.index'), { q }, { preserveState: true, replace: true }), 300);
});

const editing = ref(null);
const open = ref(false);
const form = useForm({ name: '', email: '', password: '', pin: '', role: 'cashier', is_active: true, locale: null });

function edit(user = null) {
    editing.value = user;
    form.clearErrors();
    form.defaults({ name: user?.name ?? '', email: user?.email ?? '', password: '', pin: '', role: user?.role ?? 'cashier', is_active: user?.is_active ?? true, locale: user?.locale ?? null });
    form.reset();
    open.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    editing.value ? form.put(route('admin.users.update', editing.value.id), options) : form.post(route('admin.users.store'), options);
}
const roleOptions = () => props.roles.map((r) => ({ value: r, label: t(`role.${r}`) }));
</script>

<template>
    <Head :title="t('Users')" />
    <AdminLayout :title="t('Users')">
        <UiPageHeader :title="t('Users')" :description="t('Staff accounts, their role and cashier PIN.')">
            <UiButton icon="user-plus" @click="edit()">{{ t('New user') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <div class="border-b border-line p-4"><UiInput v-model="search" :placeholder="t('Search by name or email')" class="max-w-xs" /></div>
            <UiTable
                clickable
                :rows="users.data"
                :columns="[{ key: 'name', label: t('Name') }, { key: 'email', label: t('Email') }, { key: 'role', label: t('Role') }, { key: 'status', label: t('Status') }]"
                @row-click="edit"
            >
                <template #cell-role="{ row }"><UiBadge tone="primary">{{ t(`role.${row.role}`) }}</UiBadge></template>
                <template #cell-status="{ row }">
                    <UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Disabled') }}</UiBadge>
                    <UiBadge v-if="row.has_pin" class="ms-1">PIN</UiBadge>
                </template>
            </UiTable>
            <div class="p-4"><UiPagination :links="users.links" /></div>
        </UiCard>

        <UiModal v-model="open" :title="editing ? t('Edit user') : t('New user')">
            <form id="user-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiInput v-model="form.email" type="email" :label="t('Email')" :error="form.errors.email" required />
                <UiInput v-model="form.password" type="password" :label="t('Password')" :hint="editing ? t('Leave empty to keep the current password.') : null" :error="form.errors.password" autocomplete="new-password" />
                <UiInput v-model="form.pin" type="password" inputmode="numeric" :label="t('Cashier PIN')" :hint="t('4 to 8 digits, used to switch cashier and approve actions.')" :error="form.errors.pin" autocomplete="off" />
                <UiSelect v-model="form.role" :label="t('Role')" :options="roleOptions()" :error="form.errors.role" />
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="user-form" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
