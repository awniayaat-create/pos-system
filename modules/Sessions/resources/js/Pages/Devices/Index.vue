<script setup>
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiPageHeader, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ devices: Array, tokens: Array });
const { t } = useTrans();
const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');

function forget(device) {
    if (confirm(t('Remove this device from the list?'))) router.delete(route('admin.devices.destroy', device.id), { preserveScroll: true });
}
function revoke(token) {
    if (confirm(t('Revoke this access? The app will have to sign in again.'))) router.delete(route('admin.api-tokens.destroy', token.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Devices')" />
    <AdminLayout :title="t('Devices')">
        <UiPageHeader :title="t('Devices')" :description="t('Every screen and app that sells, and the orders each one still holds.')" />

        <UiCard :padded="false" class="mb-6">
            <UiTable
                :rows="devices"
                :columns="[{ key: 'name', label: t('Device') }, { key: 'user', label: t('User') }, { key: 'register', label: t('Register') }, { key: 'pending', label: t('Waiting to sync'), align: 'end' }, { key: 'last_seen_at', label: t('Last seen') }, { key: 'actions', label: '', align: 'end' }]"
            >
                <template #cell-name="{ row }">
                    <div class="flex items-center gap-2">
                        <span class="size-2 rounded-full" :class="row.online ? 'bg-success' : 'bg-line'" />
                        <span class="font-medium">{{ row.name || row.uuid.slice(0, 8) }}</span>
                        <span v-if="row.app_version" class="text-xs text-muted">v{{ row.app_version }}</span>
                    </div>
                    <p class="mt-0.5 max-w-xs truncate text-xs text-muted" :title="row.user_agent">{{ row.user_agent }}</p>
                </template>
                <template #cell-pending="{ row }">
                    <UiBadge v-if="row.pending" tone="warning">{{ row.pending }}</UiBadge>
                    <UiBadge v-if="row.rejected" tone="danger" class="ms-1">{{ row.rejected }} {{ t('refused') }}</UiBadge>
                    <span v-if="!row.pending && !row.rejected" class="text-muted">0</span>
                </template>
                <template #cell-last_seen_at="{ row }"><span class="num text-muted">{{ when(row.last_seen_at) }}</span></template>
                <template #cell-actions="{ row }">
                    <UiButton size="sm" variant="ghost" :disabled="row.pending > 0" @click="forget(row)"><UiIcon name="trash-2" :size="16" /></UiButton>
                </template>
                <template #empty><UiEmptyState icon="tablet-smartphone" :title="t('No devices yet')" :description="t('A device shows here once it opens the cashier screen.')" /></template>
            </UiTable>
        </UiCard>

        <h2 class="mb-3 text-lg font-semibold">{{ t('Paired apps') }}</h2>
        <UiCard :padded="false">
            <UiTable
                :rows="tokens"
                :columns="[{ key: 'name', label: t('App') }, { key: 'user', label: t('User') }, { key: 'created_at', label: t('Paired') }, { key: 'last_used_at', label: t('Last used') }, { key: 'actions', label: '', align: 'end' }]"
            >
                <template #cell-created_at="{ row }"><span class="num text-muted">{{ when(row.created_at) }}</span></template>
                <template #cell-last_used_at="{ row }"><span class="num text-muted">{{ when(row.last_used_at) }}</span></template>
                <template #cell-actions="{ row }"><UiButton size="sm" variant="ghost" class="text-danger" @click="revoke(row)">{{ t('Revoke') }}</UiButton></template>
                <template #empty><UiEmptyState icon="key-round" :title="t('No paired apps')" :description="t('Apps sign in through the API with a user account and get their own access.')" /></template>
            </UiTable>
        </UiCard>
    </AdminLayout>
</template>
