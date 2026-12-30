<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** A store's menu as the app shows it. Names, prices and photos come from the product; the description lives here. */
const props = defineProps({ store: Object, sections: Array, art: Array });
const { t } = useTrans();
const { money } = useMoney();
const item = ref(null);
const form = useForm({ description: '', art: null, is_popular: false });
function edit(row) {
    item.value = row;
    form.defaults({ description: row.description ?? '', art: row.art, is_popular: row.popular });
    form.reset();
}
const save = () => form.post(route('admin.market.products.save', item.value.id), { preserveScroll: true, onSuccess: () => (item.value = null) });
</script>

<template>
    <Head :title="store.name" />
    <AdminLayout :title="store.name">
        <UiPageHeader :title="`${t('Menu in the app')} · ${store.name}`" :description="t('Tap a dish to describe it. Its name, price and photo are the product’s own.')">
            <Link :href="route('admin.market.index')" class="inline-flex h-10 items-center rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5">{{ t('Back') }}</Link>
        </UiPageHeader>
        <UiEmptyState v-if="!sections.length" icon="utensils" :title="t('This store has no products: pick its categories.')" />
        <section v-for="s in sections" :key="s.id" class="mb-6">
            <h2 class="mb-2 font-semibold">{{ s.name }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <button v-for="p in s.items" :key="p.id" type="button" class="text-start" @click="edit(p)">
                    <UiCard>
                        <div class="flex gap-3">
                            <img v-if="p.image" :src="p.image" alt="" class="h-16 w-16 rounded-control object-cover" />
                            <div class="min-w-0 flex-1">
                                <p class="font-medium">{{ p.name }} <UiBadge v-if="p.popular" tone="warning">{{ t('Popular') }}</UiBadge> <UiBadge v-if="!p.available" tone="danger">{{ t('Sold out') }}</UiBadge></p>
                                <p class="line-clamp-2 text-sm text-muted">{{ p.description ?? t('No description') }}</p>
                                <p class="num mt-1 text-sm font-semibold text-primary">{{ money(p.price) }}</p>
                            </div>
                        </div>
                    </UiCard>
                </button>
            </div>
        </section>
        <UiModal :model-value="!!item" :title="item?.name ?? ''" @update:model-value="item = null">
            <form id="dish-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.description" :label="t('Description')" :error="form.errors.description" maxlength="300" />
                <UiSelect v-model="form.art" :label="t('Drawing (without a photo)')" :options="props.art" placeholder="—" />
                <UiToggle v-model="form.is_popular" :label="t('Popular: shown on the home page')" />
            </form>
            <template #footer><UiButton type="submit" form="dish-form" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton></template>
        </UiModal>
    </AdminLayout>
</template>
