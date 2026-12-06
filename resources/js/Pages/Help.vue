<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiCard, UiEmptyState, UiIcon, UiInput, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ title: String, intro: String, sections: Array });
const { t } = useTrans();
const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return q ? props.sections.filter((s) => s.text.includes(q)) : props.sections;
});
</script>

<template>
    <Head :title="t('User guide')" />
    <AdminLayout :title="t('User guide')">
        <UiPageHeader :title="title" :description="t('How to use the system, step by step.')" />
        <div class="grid gap-6 lg:grid-cols-[16rem_1fr]">
            <aside class="lg:sticky lg:top-4 lg:self-start">
                <UiInput v-model="search" :placeholder="t('Search the guide')" data-test="guide-search" />
                <nav class="mt-3 hidden space-y-0.5 lg:block">
                    <a v-for="s in shown" :key="s.id" :href="`#${s.id}`" class="block rounded-control px-3 py-1.5 text-sm text-muted hover:bg-surface-2 hover:text-ink">{{ s.title }}</a>
                </nav>
            </aside>
            <div class="min-w-0 space-y-4">
                <div v-if="!search" class="guide text-muted" v-html="intro" />
                <UiCard v-for="s in shown" :id="s.id" :key="s.id" :title="s.title" class="scroll-mt-4">
                    <div class="guide" v-html="s.html" />
                </UiCard>
                <UiCard v-if="!shown.length">
                    <UiEmptyState icon="search-x" :title="t('Nothing found')" :description="t('Try another word.')" />
                </UiCard>
                <p class="flex items-center gap-2 text-sm text-muted"><UiIcon name="circle-help" :size="16" />{{ t('Still stuck? Ask the person who set up the system for you.') }}</p>
            </div>
        </div>
    </AdminLayout>
</template>

<style scoped>
.guide :deep(p) { margin: 0.5rem 0; line-height: 1.8; }
.guide :deep(ol) { list-style: decimal; padding-inline-start: 1.25rem; margin: 0.5rem 0; }
.guide :deep(ul) { list-style: disc; padding-inline-start: 1.25rem; margin: 0.5rem 0; }
.guide :deep(li) { margin: 0.35rem 0; line-height: 1.8; }
.guide :deep(strong) { color: rgb(var(--color-text)); font-weight: 600; }
.guide :deep(code) { direction: ltr; unicode-bidi: isolate; background: rgb(var(--color-surface-2)); border-radius: 4px; padding: 0 4px; font-size: 0.85em; }
.guide :deep(blockquote) { border-inline-start: 3px solid rgb(var(--color-primary)); padding-inline-start: 0.75rem; color: rgb(var(--color-muted)); }
</style>
