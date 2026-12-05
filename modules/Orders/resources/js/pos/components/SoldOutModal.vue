<script setup>
import { computed, ref, watch } from 'vue';
import { UiBadge, UiButton, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { usePos } from '../store';

/** Sold out ("86"): one tap takes an item off this screen, the waiters and the delivery apps. */
const open = defineModel({ type: Boolean });
const pos = usePos();
const { t } = useTrans();
const search = ref('');
const busy = ref(null);
watch(open, (v) => v && (search.value = ''));

const list = computed(() => {
    const q = search.value.trim().toLowerCase();
    return pos.products
        .filter((p) => !q || p.name.toLowerCase().includes(q) || p.name_alt?.toLowerCase().includes(q) || p.sku?.toLowerCase() === q)
        .sort((a, b) => (a.available === false ? 0 : 1) - (b.available === false ? 0 : 1))
        .slice(0, 60);
});

async function toggle(product) {
    busy.value = product.id;
    const ok = await pos.setAvailability(product, product.available === false);
    busy.value = null;
    if (!ok) window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: t('No connection: try again.') } }));
}
</script>

<template>
    <UiModal v-model="open" :title="t('Sold out items')" size="lg">
        <p class="mb-3 text-sm text-muted">{{ t('A sold out item cannot be sold here, by the waiters or on the delivery apps until it is back on sale.') }}</p>
        <UiInput v-model="search" :placeholder="t('Search products')" class="mb-3" />
        <ul class="max-h-[55vh] divide-y divide-line overflow-y-auto">
            <li v-for="p in list" :key="p.id" class="flex items-center justify-between gap-3 py-2">
                <span class="font-medium">{{ p.name }} <UiBadge v-if="p.available === false" tone="danger">{{ t('Sold out') }}</UiBadge></span>
                <UiButton size="sm" :variant="p.available === false ? 'success' : 'secondary'" :icon="p.available === false ? 'rotate-ccw' : 'ban'" :loading="busy === p.id" @click="toggle(p)">
                    {{ p.available === false ? t('Back on sale') : t('Mark sold out') }}
                </UiButton>
            </li>
        </ul>
    </UiModal>
</template>
