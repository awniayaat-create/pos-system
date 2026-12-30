<script setup>
import { computed, ref } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ products: Array, categories: Array });
const emit = defineEmits(['add']);
const search = defineModel('search', { type: String, default: '' });
const { t } = useTrans();
const { money } = useMoney();
const category = ref(null);

const childrenOf = (id) => props.categories.filter((c) => c.parent_id === id).map((c) => c.id);
const inCategory = (p) => {
    if (!category.value) return true;
    const ids = [category.value, ...childrenOf(category.value)];
    return ids.includes(p.category_id);
};
const visible = computed(() => {
    const q = search.value.trim().toLowerCase();
    // Variants (sizes, colours) sit behind their product, unless a search names one.
    return props.products.filter((p) =>
        q ? p.name.toLowerCase().includes(q) || p.name_alt?.toLowerCase().includes(q) || p.sku?.toLowerCase() === q || p.barcodes.some((b) => b.barcode === q) : !p.parent_id && inCategory(p),
    );
});
const topCategories = computed(() => props.categories.filter((c) => !c.parent_id));
const colorOf = (p) => p.color ?? props.categories.find((c) => c.id === p.category_id)?.color ?? null;
</script>

<template>
    <div class="flex h-full min-h-0 flex-col">
        <div class="flex gap-2 overflow-x-auto bg-bg px-3 pb-1 pt-3 [scrollbar-width:none]">
            <button type="button" class="shrink-0 rounded-full border px-4 py-2 text-sm font-semibold transition" :class="!category ? 'border-primary bg-primary text-primary-fg' : 'border-line bg-surface hover:border-primary/60'" @click="category = null">{{ t('All') }}</button>
            <button
                v-for="c in topCategories"
                :key="c.id"
                type="button"
                class="flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold transition"
                :class="category === c.id ? 'border-primary bg-primary text-primary-fg' : 'border-line bg-surface hover:border-primary/60'"
                @click="category = c.id; search = ''"
            >
                <span class="h-2.5 w-2.5 rounded-full" :style="{ background: c.color ?? '#94a3b8' }" />{{ c.name }}
            </button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-2 sm:p-3">
            <!-- Phones: three compact cards a row; wider screens: as many 8.5rem cards as fit. -->
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] sm:gap-3">
                <button
                    v-for="p in visible"
                    :key="p.id"
                    type="button"
                    class="group relative flex flex-col overflow-hidden rounded-card border border-line bg-surface text-start shadow-card transition hover:-translate-y-0.5 hover:border-primary/60 hover:shadow-pop active:translate-y-0 active:scale-[0.97]"
                    :class="{ 'opacity-50 grayscale': p.available === false }"
                    @click="emit('add', p)"
                >
                    <div class="m-1.5 flex aspect-[2/1] overflow-hidden rounded-control items-center justify-center bg-surface-2 sm:aspect-[4/3]" :style="!p.image && colorOf(p) ? { background: `${colorOf(p)}22` } : null">
                        <img v-if="p.image" :src="p.image" class="h-full w-full object-cover" alt="" loading="lazy" />
                        <span v-else class="text-xl font-semibold sm:text-2xl" :style="{ color: colorOf(p) ?? 'rgb(var(--color-muted))' }">{{ p.name.charAt(0) }}</span>
                    </div>
                    <div class="flex flex-1 flex-col justify-between gap-1 px-2.5 pb-2.5 pt-0.5">
                        <p class="line-clamp-2 text-xs font-semibold leading-snug sm:text-sm">{{ p.name }}</p>
                        <p class="num text-xs font-bold text-primary sm:text-sm">{{ money(p.price) }}<span v-if="p.uom !== 'unit'" class="text-xs font-normal text-muted"> / {{ t(p.uom) }}</span></p>
                    </div>
                    <span v-if="p.available === false" class="absolute start-2 top-2 rounded-full bg-danger px-2 py-0.5 text-xs font-semibold text-primary-fg">{{ t('Sold out') }}</span>
                    <UiIcon v-if="p.weighable" name="scale" :size="14" class="absolute end-2 top-2 text-muted" />
                </button>
            </div>
            <div v-if="!visible.length" class="py-16 text-center text-muted">
                <UiIcon name="search-x" :size="32" class="mx-auto mb-2" />
                {{ t('No product matches') }}
            </div>
        </div>
    </div>
</template>
