<script setup>
import { reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiCard, UiEmptyState, UiPageHeader, UiPagination, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ sessions: Object, configs: Array, filters: Object });
const { t } = useTrans();
const { money } = useMoney();
const filters = reactive({ config: props.filters.config ?? null, state: props.filters.state ?? null });
watch(filters, () => router.get(route('admin.sessions.index'), filters, { preserveState: true, replace: true }));
const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');
</script>

<template>
    <Head :title="t('Sessions')" />
    <AdminLayout :title="t('Sessions')">
        <UiPageHeader :title="t('Sessions')" :description="t('Every opening and closing of a register, with its Z report.')" />
        <UiCard :padded="false">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-3">
                <UiSelect v-model="filters.config" :options="configs.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('All registers')" />
                <UiSelect v-model="filters.state" :options="{ opened: t('Open'), closed: t('Closed') }" :placeholder="t('All')" />
            </div>
            <UiTable
                clickable
                :rows="sessions.data"
                :columns="[{ key: 'name', label: t('Session') }, { key: 'opened_by', label: t('Opened by') }, { key: 'opened_at', label: t('Opened') }, { key: 'closed_at', label: t('Closed') }, { key: 'total', label: t('Total'), align: 'end' }, { key: 'difference', label: t('Difference'), align: 'end' }]"
                @row-click="(row) => router.visit(route('admin.sessions.show', row.id))"
            >
                <template #cell-name="{ row }">
                    <span class="font-medium">{{ row.name }}</span> <span class="text-muted">{{ row.register }}</span>
                    <UiBadge v-if="row.state === 'opened'" tone="success" class="ms-1">{{ t('Open') }}</UiBadge>
                </template>
                <template #cell-opened_at="{ row }"><span class="num text-muted">{{ when(row.opened_at) }}</span></template>
                <template #cell-closed_at="{ row }"><span class="num text-muted">{{ when(row.closed_at) }}</span></template>
                <template #cell-total="{ row }">{{ row.total === null ? '—' : money(row.total) }}</template>
                <template #cell-difference="{ row }"><span :class="row.difference ? 'text-danger' : 'text-muted'">{{ row.difference === null ? '—' : money(row.difference) }}</span></template>
                <template #empty><UiEmptyState icon="calendar-clock" :title="t('No sessions yet')" :description="t('Open a register from the cashier screen to start selling.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="sessions.links" /></div>
        </UiCard>
    </AdminLayout>
</template>
