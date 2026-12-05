<script setup>
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import SessionReport from '../../Components/SessionReport.vue';

defineProps({ report: Object });
const { t } = useTrans();
</script>

<template>
    <Head :title="report.session.name" />
    <AdminLayout :title="t('Sessions')">
        <UiPageHeader :title="`${t('Session')} ${report.session.name}`">
            <UiButton variant="secondary" icon="arrow-left" :href="route('admin.sessions.index')">{{ t('Back') }}</UiButton>
            <UiButton variant="secondary" icon="printer" onclick="window.print()">{{ t('Print') }}</UiButton>
        </UiPageHeader>
        <UiCard class="max-w-3xl"><SessionReport :report="report" /></UiCard>
    </AdminLayout>
</template>
