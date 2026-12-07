<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { findLocations, groupPlaces, searchPlaced } from '../store-layout';

/**
 * "Where is it?": type a name, a SKU or scan a barcode; the products on the
 * map show at once, and the server is asked for the rest (a product not on any
 * shelf yet says so). Emits the place to show.
 */
const props = defineProps({ map: { type: Object, required: true }, findUrl: String, autofocus: Boolean });
const emit = defineEmits(['show']);
const { t } = useTrans();

const q = ref('');
const remote = ref([]);
const open = ref(false);
const input = ref(null);
let timer;
let quiet = false; // the field shows the chosen product's name: no new search for it

const local = computed(() => searchPlaced(props.map, q.value));
const results = computed(() => {
    const seen = new Set(local.value.map((p) => p.id));
    return [...local.value, ...remote.value.filter((p) => !seen.has(p.id))].slice(0, 12).map((p) => {
        const places = findLocations(props.map, p.id);
        return { product: p, places, groups: groupPlaces(places) };
    });
});

watch(q, (value) => {
    clearTimeout(timer);
    if (quiet) return (quiet = false);
    open.value = !!value.trim();
    if (!props.findUrl || value.trim().length < 2) return (remote.value = []);
    timer = setTimeout(async () => {
        try {
            remote.value = (await axios.get(props.findUrl, { params: { q: value.trim() } })).data.products;
        } catch {
            remote.value = [];
        }
    }, 250);
});

function pick(r, place = r.places[0]) {
    if (!place) return;
    emit('show', { product_id: r.product.id, area_id: place.area.id, fixture_id: place.fixture.id, slot_id: place.slot.id });
    open.value = false;
}
/** Enter (a scanner ends with it): the first match. */
async function enter() {
    clearTimeout(timer);
    if (props.findUrl && q.value.trim()) {
        try {
            remote.value = (await axios.get(props.findUrl, { params: { q: q.value.trim() } })).data.products;
        } catch {
            // the local matches will do
        }
    }
    const first = results.value.find((r) => r.places.length);
    if (first) {
        pick(first);
        quiet = true;
        q.value = first.product.name;
        open.value = false;
    }
}
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <div class="relative" data-tour="store-search">
        <UiIcon name="search" :size="16" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted" />
        <input
            ref="input"
            v-model="q"
            type="search"
            class="ui-field h-11 ps-9"
            :placeholder="t('Where is it? Type or scan a product')"
            :autofocus="autofocus"
            data-test="store-search"
            @focus="open = !!q.trim()"
            @keydown.enter.prevent="enter"
            @keydown.esc="open = false"
        />
        <div v-if="open && results.length" class="absolute inset-x-0 top-12 z-30 max-h-80 overflow-y-auto rounded-card border border-line bg-surface p-1 shadow-pop">
            <div v-for="r in results" :key="r.product.id" class="rounded-control px-3 py-2 hover:bg-surface-2">
                <button type="button" class="flex w-full items-center justify-between gap-2 text-start" :disabled="!r.places.length" @click="pick(r)">
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-medium">{{ r.product.name }}</span>
                        <span class="num block text-xs text-muted">{{ r.product.sku }}<template v-if="r.product.on_hand !== null"> · {{ t('On hand') }} {{ r.product.on_hand }}</template></span>
                    </span>
                    <span v-if="!r.places.length" class="shrink-0 text-xs text-muted">{{ t('Not on a shelf yet') }}</span>
                </button>
                <div v-if="r.places.length" class="mt-1 flex flex-wrap gap-1">
                    <button
                        v-for="g in r.groups.slice(0, 6)"
                        :key="g.slot.id"
                        type="button"
                        class="num rounded-full bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary hover:bg-primary hover:text-primary-fg"
                        @click="pick(r, g)"
                    >{{ map.areas.length > 1 ? `${g.area.name} · ` : '' }}{{ g.fixture.code }} · {{ t('Level') }} {{ g.level }} · {{ g.from === g.to ? g.from : `${g.from}–${g.to}` }}</button>
                    <span v-if="r.groups.length > 6" class="num px-1 text-[11px] text-muted">+{{ r.groups.length - 6 }}</span>
                </div>
            </div>
        </div>
        <div v-else-if="open && q.trim().length > 1" class="absolute inset-x-0 top-12 z-30 rounded-card border border-line bg-surface p-3 text-sm text-muted shadow-pop">{{ t('No product found') }}</div>
    </div>
</template>
