<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ counts: Object, locations: Array });
const { t } = useTrans();
const { can } = useCan();
const open = ref(false);
const form = useForm({ location_id: props.locations[0]?.id, note: '' });
const states = { draft: ['In progress', 'warning'], done: ['Done', 'success'], cancelled: ['Cancelled', 'neutral'] };
</script>

<template>
    <Head :title="t('Stock counts')" />
    <AdminLayout :title="t('Stock counts')">
        <UiPageHeader :title="t('Stock counts')" :description="t('Count a location, compare with the system, and fix the differences in one go.')">
            <UiButton v-if="can('stock.adjust')" icon="clipboard-list" @click="open = true">{{ t('Start a count') }}</UiButton>
        </UiPageHeader>
        <UiCard :padded="false">
            <UiTable
                clickable
                :rows="counts.data"
                :columns="[{ key: 'number', label: t('Number') }, { key: 'location', label: t('Location') }, { key: 'lines_count', label: t('Products'), align: 'end' }, { key: 'user', label: t('Started by') }, { key: 'state', label: t('State') }]"
                @row-click="(row) => router.visit(route('admin.counts.show', row.id))"
            >
                <template #cell-number="{ row }"><span class="num font-medium">{{ row.number }}</span></template>
                <template #cell-location="{ row }">{{ row.location?.name }}</template>
                <template #cell-user="{ row }"><span class="text-muted">{{ row.user?.name }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="states[row.state][1]">{{ t(states[row.state][0]) }}</UiBadge></template>
                <template #empty><UiEmptyState icon="clipboard-list" :title="t('No counts yet')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="counts.links" /></div>
        </UiCard>

        <UiModal v-model="open" :title="t('Start a count')" size="sm">
            <form id="count-form" class="space-y-4" @submit.prevent="form.post(route('admin.counts.store'))">
                <UiSelect v-model="form.location_id" :label="t('Location')" :options="locations.map((l) => ({ value: l.id, label: l.name }))" />
                <UiInput v-model="form.note" :label="t('Note')" :placeholder="t('e.g. end of month')" />
                <p class="text-xs text-muted">{{ t('The quantities the system expects are frozen now. Sales made while you count are taken into account.') }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="count-form" :loading="form.processing">{{ t('Start') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
