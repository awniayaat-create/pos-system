<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { KINDS } from '../store-layout';

/**
 * A store area in 3D: fixtures with their products, a code marker on every
 * fixture, red markers where shelves need filling, and a big marker on the
 * product being looked for. three.js loads only when this opens.
 */
const props = defineProps({
    area: { type: Object, required: true },
    products: { type: Object, default: () => ({}) },
    focus: { type: Object, default: null }, // { product_id, fixture_id, slot_id } of the place to show
    selected: { type: [Number, String], default: null }, // a fixture being edited
    showLow: { type: Boolean, default: true },
    labels: { type: Boolean, default: true },
});
const emit = defineEmits(['pick-fixture', 'pick-slot', 'unsupported']);
const { t } = useTrans();

const host = ref(null);
const loading = ref(true);
const autoRotate = ref(false);
const stage = shallowRef(null);
const scene = shallowRef(null);
const els = new Map();
let lib = null;

const rtl = () => document.documentElement.dir === 'rtl';
const storage = computed(() => props.area.fixtures.filter((f) => KINDS[f.kind]?.storage));
const landmarks = computed(() => props.area.fixtures.filter((f) => !KINDS[f.kind]?.storage));
const lowByFixture = computed(() => Object.fromEntries(props.area.fixtures.map((f) => [f.id, f.slots.filter((s) => s.low).length]).filter(([, n]) => n)));
const focusProduct = computed(() => (props.focus ? props.products[props.focus.product_id] : null));
const focusFixture = computed(() => props.area.fixtures.find((f) => f.id === props.focus?.fixture_id) ?? null);
const focusSlot = computed(() => focusFixture.value?.slots.find((s) => s.id === props.focus?.slot_id) ?? null);

function bind(key, el) {
    if (el) els.set(key, el);
    else els.delete(key);
    place(key);
}
function place(key) {
    const el = els.get(key);
    const s = scene.value;
    if (!el || !s || !stage.value) return;
    if (key === 'focus') {
        const p = focusSlot.value && s.slotPoint(focusFixture.value.id, focusSlot.value.id);
        if (p) stage.value.addHotspot(key, el, p);
        return;
    }
    const id = key.split(':')[1];
    const o = s.fixtures.get(Number(id)) ?? s.fixtures.get(id);
    if (!o) return;
    stage.value.addHotspot(key, el, { x: o.x, y: o.height + 0.25, z: o.z });
}

function build() {
    if (!stage.value) return;
    scene.value?.dispose();
    stage.value.clearHotspots();
    scene.value = lib.buildStore(stage.value, { area: props.area, products: props.products, rtl: rtl() });
    for (const key of els.keys()) place(key);
    paint();
}
function paint() {
    scene.value?.highlight(props.focus?.product_id ?? null, { fixtureId: props.selected ?? props.focus?.fixture_id ?? null });
    place('focus');
}

onMounted(async () => {
    const [{ createStage, webglAvailable }, mod] = await Promise.all([import('@/three/stage'), import('../three/store-scene')]);
    if (!host.value) return;
    if (!webglAvailable()) {
        loading.value = false;
        return emit('unsupported');
    }
    lib = mod;
    stage.value = createStage(host.value, {
        onPick: (value) => {
            const [kind, id] = String(value).split(':');
            if (kind === 'slot') {
                for (const f of props.area.fixtures) {
                    const slot = f.slots.find((s) => String(s.id) === id);
                    if (slot) return emit('pick-slot', { fixture: f, slot });
                }
            } else {
                const f = props.area.fixtures.find((x) => String(x.id) === id);
                if (f) emit('pick-fixture', f);
            }
        },
    });
    build();
    resetView(0);
    loading.value = false;
});
onBeforeUnmount(() => {
    scene.value?.dispose();
    stage.value?.dispose();
});

watch(() => JSON.stringify([props.area.id, props.area.cols, props.area.rows, props.area.fixtures]), build);
watch(() => [props.focus?.product_id, props.focus?.slot_id, props.selected], () => {
    paint();
    if (focusSlot.value) flyToFocus();
});
watch(autoRotate, (on) => stage.value?.setAutoRotate(on));

function resetView(duration = 700) {
    stage.value?.frame(props.area.cols, props.area.rows, { duration });
}
function topView() {
    stage.value?.frame(props.area.cols, props.area.rows, { top: true });
}
function flyToFocus() {
    const o = scene.value?.fixtures.get(focusFixture.value?.id);
    if (!o) return;
    // Stand in the aisle in front of the place, a little above eye level.
    const p = scene.value.slotPoint(o.fixture.id, focusSlot.value.id) ?? { x: o.x, y: 1.2, z: o.z };
    stage.value.flyTo({ x: p.x, y: Math.max(1, p.y - 0.3), z: p.z }, { distance: 11, polar: 0.78, azimuth: o.group.rotation.y });
}
defineExpose({ resetView, flyToFocus });
</script>

<template>
    <div class="relative h-full w-full overflow-hidden rounded-card border border-line bg-gradient-to-b from-surface-2 to-bg" data-tour="store-3d">
        <div ref="host" class="absolute inset-0" />

        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <template v-if="labels">
                <button
                    v-for="f in storage"
                    :key="`code:${f.id}`"
                    :ref="(el) => bind(`code:${f.id}`, el)"
                    type="button"
                    style="left: -9999px"
                    class="flex flex-col items-center"
                    :data-tour="f === storage[0] ? 'store-pin' : null"
                    @click="emit('pick-fixture', f)"
                >
                    <span class="num flex items-center gap-1 whitespace-nowrap rounded-full border py-0.5 pe-1 ps-2 text-[11px] font-bold shadow-card backdrop-blur" :class="f.id === selected || f.id === focus?.fixture_id ? 'border-primary bg-primary text-primary-fg' : 'border-line bg-surface/95 text-ink'">
                        {{ f.code }}
                        <!-- places on it that need filling -->
                        <span v-if="showLow && lowByFixture[f.id]" class="flex items-center gap-0.5 rounded-full bg-danger px-1.5 text-[10px] text-white" :title="t('Needs filling')" :data-tour="Number(Object.keys(lowByFixture)[0]) === f.id ? 'store-low' : null">
                            <UiIcon name="triangle-alert" :size="10" />{{ lowByFixture[f.id] }}
                        </span>
                        <span v-else class="w-1" />
                    </span>
                    <span class="h-2 w-px bg-ink/40" />
                </button>
                <div v-for="f in landmarks" :key="`code:${f.id}`" :ref="(el) => bind(`code:${f.id}`, el)" style="left: -9999px; pointer-events: none" class="flex flex-col items-center">
                    <span class="flex items-center gap-1 whitespace-nowrap rounded-control bg-ink/75 px-2 py-0.5 text-[11px] font-medium text-white shadow"><UiIcon :name="KINDS[f.kind].icon" :size="12" />{{ f.code || t(KINDS[f.kind].label) }}</span>
                </div>
            </template>
            <div v-if="focusProduct && focusSlot" :ref="(el) => bind('focus', el)" style="left: -9999px; pointer-events: none" class="flex flex-col items-center" data-test="store-focus">
                <span class="max-w-56 rounded-card bg-primary px-3 py-1.5 text-center text-primary-fg shadow-pop">
                    <span class="block truncate text-xs font-semibold">{{ focusProduct.name }}</span>
                    <span class="num block text-[11px] opacity-90">{{ focusFixture.code }} · {{ t('Level') }} {{ focusSlot.level }} · {{ t('Place') }} {{ focusSlot.position }}</span>
                </span>
                <span class="h-4 w-0.5 bg-primary" />
                <span class="relative flex h-3 w-3">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-primary opacity-70" />
                    <span class="relative inline-flex h-3 w-3 rounded-full border-2 border-white bg-primary" />
                </span>
            </div>
        </div>

        <div class="absolute end-3 top-3 flex flex-col gap-1 rounded-card border border-line bg-surface/90 p-1 shadow-card backdrop-blur" data-tour="store-tools">
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Zoom in')" @click="stage?.zoom(0.8)"><UiIcon name="zoom-in" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Zoom out')" @click="stage?.zoom(1.25)"><UiIcon name="zoom-out" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Reset view')" @click="resetView()"><UiIcon name="locate-fixed" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('View from above')" @click="topView"><UiIcon name="map" :size="16" /></button>
            <button type="button" class="rounded-control p-2" :class="autoRotate ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" :title="t('Turn slowly')" @click="autoRotate = !autoRotate"><UiIcon name="rotate-3d" :size="16" /></button>
        </div>

        <div v-if="loading" class="absolute inset-0 flex items-center justify-center text-sm text-muted">
            <span class="flex items-center gap-2"><UiIcon name="rotate-3d" class="animate-spin" />{{ t('Loading the 3D view…') }}</span>
        </div>
    </div>
</template>
