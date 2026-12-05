<script setup>
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiCard, UiEmptyState, UiPageHeader, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ modules: Array });
const { t } = useTrans();
const set = (m, enabled) => router.put(route('admin.modules.update', m.name), { enabled }, { preserveScroll: true });
</script>

<template>
    <Head :title="t('Modules')" />
    <AdminLayout :title="t('Modules')">
        <UiPageHeader :title="t('Modules')" :description="t('Switch optional features on or off. Core modules are always on.')" />
        <UiCard v-if="!modules.length"><UiEmptyState icon="blocks" :title="t('No modules installed')" /></UiCard>
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <UiCard v-for="m in modules" :key="m.name">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-semibold">{{ m.title }}</h3>
                        <p class="num text-xs text-muted">{{ m.name }} · v{{ m.version }}</p>
                    </div>
                    <UiBadge v-if="m.core" tone="primary">{{ t('Core') }}</UiBadge>
                </div>
                <p v-if="m.requires.length" class="mb-3 text-xs text-muted">{{ t('Requires') }}: {{ m.requires.join(', ') }}</p>
                <UiToggle :model-value="m.enabled" :disabled="m.core" :label="m.enabled ? t('On') : t('Off')" @update:model-value="(v) => set(m, v)" />
            </UiCard>
        </div>
    </AdminLayout>
</template>
