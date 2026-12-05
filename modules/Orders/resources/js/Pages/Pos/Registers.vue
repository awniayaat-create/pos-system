<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiIcon, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

defineProps({ configs: Array });
const { t } = useTrans();
</script>

<template>
    <Head :title="t('Cashier')" />
    <AdminLayout :title="t('Cashier')">
        <UiPageHeader :title="t('Choose a register')" />
        <UiCard v-if="!configs.length"><UiEmptyState icon="monitor-smartphone" :title="t('No registers yet')" :description="t('Create a register to start selling.')" /></UiCard>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link v-for="c in configs" :key="c.id" :href="route('pos.screen', c.id)">
                <UiCard class="transition hover:border-primary/60">
                    <div class="flex items-center gap-4">
                        <span class="flex h-12 w-12 items-center justify-center rounded-card bg-primary/10 text-primary"><UiIcon name="monitor-smartphone" :size="24" /></span>
                        <div>
                            <p class="font-semibold">{{ c.name }}</p>
                            <p class="text-sm" :class="c.open_session ? 'text-success' : 'text-muted'">{{ c.open_session ? `${t('Open')} · ${c.open_session.opened_by}` : t('Closed') }}</p>
                        </div>
                    </div>
                </UiCard>
            </Link>
        </div>
    </AdminLayout>
</template>
