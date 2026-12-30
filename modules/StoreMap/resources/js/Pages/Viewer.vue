<script setup>
import { computed, defineAsyncComponent, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { UiEmptyState, UiIcon, UiTour } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { tourSeen } from '@/ui/components/tour';
import StoreFinder from '../Components/StoreFinder.vue';
import { findLocations, groupPlaces, lowSlots } from '../store-layout';

/**
 * The store map for staff (phones, tablets, the till): the shop in 3D, a
 * search that flies to where a product sits, and the shelves that need
 * filling. Opened with ?product=ID it starts on that product.
 */
const Store3D = defineAsyncComponent(() => import('../Components/Store3D.vue'));
const props = defineProps({ map: Object, canManage: Boolean, focus: Number });
const { t } = useTrans();

const areaId = ref(props.map.areas[0]?.id ?? null);
const area = computed(() => props.map.areas.find((a) => a.id === areaId.value) ?? null);
const place = ref(null); // { product_id, area_id, fixture_id, slot_id }
const fixture = ref(null); // tapped fixture: its levels in the side panel
const panel = ref('low'); // low | fixture
const touring = ref(false);
// Low places, side-by-side facings of one product joined (A1 · level 2 · 3–6).
const low = computed(() => groupPlaces(lowSlots(props.map)).map((g) => ({ ...g, product: props.map.products[g.slot.product_id] })).sort((a, b) => (a.product?.on_hand ?? 0) - (b.product?.on_hand ?? 0)));

function show(p) {
    areaId.value = p.area_id;
    place.value = p;
    fixture.value = props.map.areas.find((a) => a.id === p.area_id)?.fixtures.find((f) => f.id === p.fixture_id) ?? null;
    panel.value = 'fixture';
}
function pickFixture(f) {
    fixture.value = f;
    panel.value = 'fixture';
}
function pickSlot({ fixture: f, slot }) {
    show({ product_id: slot.product_id, area_id: areaId.value, fixture_id: f.id, slot_id: slot.id });
}
const levels = computed(() => {
    const f = fixture.value;
    if (!f) return [];
    return Array.from({ length: f.levels }, (_, i) => f.levels - i).map((level) => ({
        level,
        slots: f.slots.filter((s) => s.level === level).sort((a, b) => a.position - b.position),
    }));
});

onMounted(() => {
    if (props.focus) {
        const first = findLocations(props.map, props.focus)[0];
        if (first) show({ product_id: props.focus, area_id: first.area.id, fixture_id: first.fixture.id, slot_id: first.slot.id });
    }
    if (area.value && !tourSeen('store3d')) setTimeout(() => (touring.value = true), 1200);
});

const steps = computed(() => [
    { target: '[data-tour=store-3d]', beacon: 'center', icon: 'rotate-3d', title: t('Your shop in 3D'), body: t('Every shelf, fridge and table with the products on it. Drag to turn, pinch or scroll to zoom.') },
    { target: '[data-tour=store-search]', icon: 'search', title: t('Find any product'), body: t('Type a name or scan a barcode: the view flies to its shelf and a marker shows the level and place.') },
    { target: '[data-tour=store-pin]', icon: 'map-pin', title: t('A marker on every fixture'), body: t('The code staff use (A1, Fridge 2). Tap it to see what is on each level.') },
    ...(low.value.length ? [{ target: '[data-tour=store-low]', icon: 'triangle-alert', title: t('Shelves that need filling'), body: t('Red markers show places where stock ran low or out. The list beside the view says what to bring.') }] : []),
    { target: '[data-tour=store-tools]', icon: 'locate-fixed', title: t('View tools'), body: t('Zoom, go back to the full view, look from above, or let it turn slowly on a spare screen.') },
]);
</script>

<template>
    <Head :title="t('Store map')" />
    <div class="flex h-screen flex-col bg-bg text-ink">
        <header class="on-wall flex shrink-0 flex-wrap items-center gap-2 bg-wall px-3 py-2">
            <Link :href="route('dashboard')" class="rounded-control p-2 hover:bg-ink/5" :title="t('Back office')"><UiIcon name="arrow-left" class="rtl:rotate-180" /></Link>
            <h1 class="me-2 font-semibold">{{ t('Store map') }}</h1>
            <div v-if="map.areas.length > 1" class="flex gap-1">
                <button
                    v-for="a in map.areas" :key="a.id" type="button"
                    class="rounded-control px-3 py-1.5 text-sm font-medium"
                    :class="a.id === areaId ? 'bg-primary text-primary-fg' : 'text-muted hover:bg-surface-2'"
                    @click="areaId = a.id"
                >{{ a.name }}</button>
            </div>
            <StoreFinder :map="map" :find-url="route('storemap.find')" class="on-surface order-last w-full text-ink sm:order-none sm:ms-auto sm:w-96" @show="show" />
            <button v-if="area" type="button" class="flex items-center gap-1 rounded-control px-2 py-1.5 text-xs font-medium text-muted hover:bg-ink/5" @click="touring = true">
                <UiIcon name="circle-help" :size="15" />{{ t('How it works') }}
            </button>
            <Link v-if="canManage" :href="route('admin.storemap.editor')" class="flex items-center gap-1 rounded-control px-2 py-1.5 text-xs font-medium text-primary hover:bg-primary/5"><UiIcon name="pencil" :size="15" />{{ t('Edit') }}</Link>
        </header>

        <UiEmptyState v-if="!area" class="m-auto" icon="box" :title="t('No store map yet')" :description="t('Draw the shop\'s shelves, then put each product in its place.')">
            <Link v-if="canManage" :href="route('admin.storemap.editor')" class="inline-flex items-center gap-2 rounded-control bg-primary px-4 py-2 text-sm font-medium text-primary-fg"><UiIcon name="plus" :size="16" />{{ t('Draw the store') }}</Link>
        </UiEmptyState>

        <main v-else class="grid min-h-0 flex-1 gap-3 p-3 lg:grid-cols-[1fr_20rem]">
            <div class="relative min-h-[60vh] lg:min-h-0">
                <Store3D :key="area.id" :area="area" :products="map.products" :focus="place?.area_id === area.id ? place : null" @pick-fixture="pickFixture" @pick-slot="pickSlot" />
            </div>

            <aside class="flex min-h-0 flex-col rounded-card border border-line bg-surface">
                <div class="flex border-b border-line p-1">
                    <button type="button" class="flex flex-1 items-center justify-center gap-1.5 rounded-control py-2 text-sm font-medium" :class="panel === 'low' ? 'bg-surface-2 text-ink' : 'text-muted'" @click="panel = 'low'">
                        <UiIcon name="triangle-alert" :size="15" />{{ t('Needs filling') }}<span v-if="low.length" class="num rounded-full bg-danger px-1.5 text-[11px] text-white">{{ low.length }}</span>
                    </button>
                    <button type="button" class="flex flex-1 items-center justify-center gap-1.5 rounded-control py-2 text-sm font-medium" :class="panel === 'fixture' ? 'bg-surface-2 text-ink' : 'text-muted'" :disabled="!fixture" @click="panel = 'fixture'">
                        <UiIcon name="rows-3" :size="15" />{{ fixture?.code ?? t('Fixture') }}
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-2">
                    <template v-if="panel === 'low'">
                        <button
                            v-for="x in low" :key="x.slot.id" type="button"
                            class="flex w-full items-center justify-between gap-2 rounded-control px-3 py-2 text-start hover:bg-surface-2"
                            @click="show({ product_id: x.slot.product_id, area_id: x.area.id, fixture_id: x.fixture.id, slot_id: x.slot.id })"
                        >
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium">{{ x.product?.name }}</span>
                                <span class="num block text-xs text-muted">{{ x.fixture.code }} · {{ t('Level') }} {{ x.level }} · {{ x.from === x.to ? x.from : `${x.from}–${x.to}` }}</span>
                            </span>
                            <span class="num shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold" :class="(x.product?.on_hand ?? 0) <= 0 ? 'bg-danger/10 text-danger' : 'bg-warning/10 text-warning'">{{ x.product?.on_hand ?? 0 }}</span>
                        </button>
                        <p v-if="!low.length" class="p-4 text-center text-sm text-muted">{{ t('Every shelf is stocked.') }}</p>
                    </template>
                    <template v-else-if="fixture">
                        <div v-for="row in levels" :key="row.level" class="mb-2">
                            <p class="mb-1 px-1 text-xs font-semibold text-muted">{{ t('Level') }} {{ row.level }}</p>
                            <button
                                v-for="s in row.slots" :key="s.id" type="button"
                                class="flex w-full items-center justify-between gap-2 rounded-control px-3 py-1.5 text-start text-sm"
                                :class="place?.slot_id === s.id ? 'bg-primary/10 text-primary' : 'hover:bg-surface-2'"
                                @click="pickSlot({ fixture, slot: s })"
                            >
                                <span class="truncate"><span class="num me-1 text-xs text-muted">{{ s.position }}</span>{{ map.products[s.product_id]?.name }}</span>
                                <span v-if="s.low" class="h-2 w-2 shrink-0 rounded-full bg-danger" />
                            </button>
                            <p v-if="!row.slots.length" class="px-3 text-xs text-muted">{{ t('Empty') }}</p>
                        </div>
                    </template>
                </div>
            </aside>
        </main>
        <UiTour v-model="touring" storage-key="store3d" :steps="steps" />
    </div>
</template>
