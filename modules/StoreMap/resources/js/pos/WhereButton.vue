<script setup>
import { computed, defineAsyncComponent, ref } from 'vue';
import axios from 'axios';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import StoreFinder from '../Components/StoreFinder.vue';
import { where } from './where';

/** "Where is it?" in the cashier's top bar: a customer asks, the cashier points at the shelf in 3D. */
const Store3D = defineAsyncComponent(() => import('../Components/Store3D.vue'));
const { t } = useTrans();
const open = ref(false);
const map = ref(null);
const failed = ref(false);
const place = ref(null);
const finder = ref(null);
const area = computed(() => map.value?.areas.find((a) => a.id === place.value?.area_id) ?? map.value?.areas[0] ?? null);

async function show() {
    open.value = true;
    failed.value = false;
    try {
        map.value = (await axios.get(where.urls.data)).data;
    } catch {
        failed.value = !map.value;
    }
    setTimeout(() => finder.value?.focus(), 50);
}
</script>

<template>
    <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Where is it?')" data-test="where-button" @click="show">
        <UiIcon name="map-pin" />
    </button>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-40 flex flex-col bg-bg" role="dialog" :aria-label="t('Where is it?')">
            <div class="flex items-center gap-2 border-b border-line bg-surface px-3 py-2">
                <h2 class="me-2 font-semibold">{{ t('Where is it?') }}</h2>
                <StoreFinder v-if="map" ref="finder" :map="map" :find-url="where.urls.find" class="max-w-xl flex-1" @show="place = $event" />
                <div v-else class="flex-1" />
                <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Close')" @click="open = false"><UiIcon name="x" /></button>
            </div>
            <div class="relative min-h-0 flex-1 p-3">
                <Store3D v-if="area" :key="area.id" :area="area" :products="map.products" :focus="place?.area_id === area.id ? place : null" :show-low="false" />
                <p v-else-if="failed" class="p-8 text-center text-muted">{{ t('No connection: the map cannot be opened.') }}</p>
                <p v-else class="p-8 text-center text-muted">{{ t('Loading…') }}</p>
            </div>
        </div>
    </Teleport>
</template>
