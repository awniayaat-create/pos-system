<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiCard, UiEmptyState, UiPageHeader, UiPagination, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ logs: Object, filters: Object });
const { t } = useTrans();
const when = (iso) => new Date(iso).toLocaleString();
</script>

<template>
    <Head :title="t('Activity log')" />
    <AdminLayout :title="t('Activity log')">
        <UiPageHeader :title="t('Activity log')" :description="t('Sensitive actions, who did them and who approved them.')" />
        <UiCard :padded="false">
            <UiTable :rows="logs.data" :columns="[{ key: 'created_at', label: t('Time') }, { key: 'user', label: t('User') }, { key: 'action', label: t('Action') }, { key: 'meta', label: t('Details') }]">
                <template #cell-created_at="{ row }"><span class="num whitespace-nowrap text-muted">{{ when(row.created_at) }}</span></template>
                <template #cell-user="{ row }">
                    {{ row.user?.name ?? '—' }}
                    <span v-if="row.approver" class="block text-xs text-muted">{{ t('Approved by') }} {{ row.approver.name }}</span>
                </template>
                <template #cell-action="{ row }"><UiBadge>{{ row.action }}</UiBadge></template>
                <template #cell-meta="{ row }"><code class="text-xs text-muted">{{ row.meta ? JSON.stringify(row.meta) : '' }}</code></template>
                <template #empty><UiEmptyState icon="history" :title="t('Nothing logged yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="logs.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
