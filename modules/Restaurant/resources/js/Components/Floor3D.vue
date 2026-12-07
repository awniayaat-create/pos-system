<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/**
 * The floor in 3D: tables with their chairs, coloured by their bill, with a
 * marker over each table (total, minutes, state) and markers on the points of
 * interest (entrance, kitchen…). Drag to turn, pinch or scroll to zoom, tap a
 * table or its marker. three.js is loaded only when this view opens, so the
 * cashier screen stays light for shops that never use it.
 */
const props = defineProps({
    tables: { type: Array, default: () => [] },
    markers: { type: Array, default: () => [] },
    tickets: { type: Object, default: () => ({}) },
    now: Number,
    compact: Boolean,
    selected: { type: [Number, String], default: null }, // the back office highlights the table being edited
    showStates: { type: Boolean, default: true },
});
const emit = defineEmits(['tap', 'unsupported']);
const { t } = useTrans();
const { money } = useMoney();

const host = ref(null);
const loading = ref(true);
const hover = ref(null);
const autoRotate = ref(false);
const stage = shallowRef(null);
const floor = shallowRef(null);
const els = new Map(); // hotspot key → element
let lib = null;

const rtl = () => document.documentElement.dir === 'rtl';
const minutes = (iso) => Math.max(0, Math.round(((props.now ?? Date.now()) - new Date(iso).getTime()) / 60000));
const state = (table) => {
    const open = props.tickets[table.id] ?? [];
    if (!open.length) return 'free';
    if (open.some((x) => x.ready)) return 'ready';
    if (open.some((x) => x.unsent)) return 'unsent';
    return 'taken';
};
const states = computed(() => Object.fromEntries(props.tables.map((x) => [x.id, props.showStates ? state(x) : 'free'])));
const pin = {
    free: 'border-line bg-surface/95 text-ink',
    taken: 'border-primary bg-primary text-primary-fg',
    unsent: 'border-warning bg-warning text-white',
    ready: 'border-success bg-success text-white',
};
const dot = { free: 'bg-muted', taken: 'bg-primary', unsent: 'bg-warning', ready: 'bg-success' };
const legend = computed(() => [['free', t('Free')], ['taken', t('Taken')], ['unsent', t('Not sent')], ['ready', t('Food ready')]]);
const markerLabel = (m) => m.label || t(lib?.MARKER_TYPES[m.type]?.label ?? m.type);

function bind(key, el) {
    if (el) els.set(key, el);
    else els.delete(key);
    placeHotspot(key);
}
function placeHotspot(key) {
    const el = els.get(key);
    const f = floor.value;
    if (!el || !f || !stage.value) return;
    if (String(key).startsWith('t')) {
        const o = f.tables.get(Number(String(key).slice(1))) ?? f.tables.get(String(key).slice(1));
        if (o) stage.value.addHotspot(key, el, { x: o.x, y: o.top + 0.5, z: o.z });
    } else {
        const m = f.markers.find((x) => x.key === key);
        if (m) stage.value.addHotspot(key, el, { x: m.x, y: m.y, z: m.z });
    }
}

function build() {
    if (!stage.value) return;
    floor.value?.dispose();
    stage.value.clearHotspots();
    floor.value = lib.buildFloor(stage.value, { tables: props.tables, markers: props.markers, rtl: rtl() });
    for (const key of els.keys()) placeHotspot(key);
    paint();
}
function paint() {
    floor.value?.setStates(states.value, { hover: hover.value, focus: props.selected });
}

onMounted(async () => {
    const [{ createStage, webglAvailable }, scene] = await Promise.all([import('@/three/stage'), import('../three/floor-scene')]);
    if (!host.value) return;
    if (!webglAvailable()) {
        loading.value = false;
        return emit('unsupported');
    }
    lib = scene;
    stage.value = createStage(host.value, {
        onPick: (id) => {
            const table = props.tables.find((x) => x.id === id);
            if (table) emit('tap', table);
        },
        onHover: (id) => {
            hover.value = id;
        },
    });
    build();
    resetView(0);
    loading.value = false;
});
onBeforeUnmount(() => {
    floor.value?.dispose();
    stage.value?.dispose();
});

watch(() => JSON.stringify([props.tables.map((x) => [x.id, x.x, x.y, x.w, x.h, x.seats, x.shape]), props.markers]), build);
watch([states, hover, () => props.selected], paint);
watch(autoRotate, (on) => stage.value?.setAutoRotate(on));

function resetView(duration = 700) {
    stage.value?.frame(lib.COLS, lib.ROWS, { duration });
}
function topView() {
    stage.value?.frame(lib.COLS, lib.ROWS, { top: true });
}
function focusTable(table) {
    const o = floor.value?.tables.get(table.id);
    if (o) stage.value.flyTo({ x: o.x, y: 0, z: o.z }, { distance: 11, polar: 0.85 });
}
defineExpose({ focusTable, resetView });
</script>

<template>
    <div class="relative h-full w-full overflow-hidden rounded-card border border-line bg-gradient-to-b from-surface-2 to-bg" data-tour="floor-3d">
        <div ref="host" class="absolute inset-0" />

        <!-- markers over the scene; the stage moves them with the camera -->
        <div class="pointer-events-none absolute inset-0 overflow-hidden">
            <button
                v-for="table in tables"
                :key="`t${table.id}`"
                :ref="(el) => bind(`t${table.id}`, el)"
                type="button"
                class="group absolute flex flex-col items-center"
                style="left: -9999px"
                :data-tour="table === tables[0] ? 'floor-pin' : null"
                @click="emit('tap', table)"
                @mouseenter="hover = table.id"
                @mouseleave="hover = null"
            >
                <span
                    class="flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-semibold shadow-card backdrop-blur transition group-hover:scale-110"
                    :class="[pin[states[table.id]], table.id === selected ? 'ring-2 ring-primary ring-offset-1' : '']"
                >
                    <span>{{ table.name }}</span>
                    <template v-if="showStates && tickets[table.id]?.length">
                        <span class="num opacity-90">{{ money(tickets[table.id].reduce((s, x) => s + x.total, 0)) }}</span>
                        <span v-if="!compact" class="num flex items-center gap-0.5 opacity-80"><UiIcon name="clock" :size="11" />{{ minutes(tickets[table.id][0].opened_at) }}</span>
                    </template>
                    <span v-else-if="!compact" class="num flex items-center gap-0.5 text-muted"><UiIcon name="armchair" :size="11" />{{ table.seats }}</span>
                </span>
                <!-- the stem and the point on the table -->
                <span class="h-3 w-px bg-ink/40" />
                <span class="relative flex h-2.5 w-2.5">
                    <span v-if="states[table.id] === 'ready' || states[table.id] === 'unsent'" class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-70" :class="dot[states[table.id]]" />
                    <span class="relative inline-flex h-2.5 w-2.5 rounded-full border-2 border-white shadow" :class="dot[states[table.id]]" />
                </span>
            </button>
            <div
                v-for="m in floor?.markers ?? []"
                :key="m.key"
                :ref="(el) => bind(m.key, el)"
                class="absolute flex flex-col items-center"
                style="left: -9999px; pointer-events: none"
            >
                <span class="flex items-center gap-1 whitespace-nowrap rounded-control bg-ink/75 px-2 py-0.5 text-[11px] font-medium text-white shadow">
                    <UiIcon :name="m.icon" :size="12" />{{ markerLabel(m) }}
                </span>
                <span class="h-2 w-px bg-ink/50" />
            </div>
        </div>

        <!-- tools -->
        <div class="absolute end-3 top-3 flex flex-col gap-1 rounded-card border border-line bg-surface/90 p-1 shadow-card backdrop-blur" data-tour="floor-tools">
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Zoom in')" @click="stage?.zoom(0.8)"><UiIcon name="zoom-in" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Zoom out')" @click="stage?.zoom(1.25)"><UiIcon name="zoom-out" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('Reset view')" @click="resetView()"><UiIcon name="locate-fixed" :size="16" /></button>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :title="t('View from above')" @click="topView"><UiIcon name="map" :size="16" /></button>
            <button type="button" class="rounded-control p-2" :class="autoRotate ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" :title="t('Turn slowly')" @click="autoRotate = !autoRotate"><UiIcon name="rotate-3d" :size="16" /></button>
        </div>

        <div v-if="showStates" class="absolute bottom-3 start-3 flex flex-wrap gap-3 rounded-full border border-line bg-surface/90 px-3 py-1.5 text-xs text-muted shadow-card backdrop-blur" data-tour="floor-legend">
            <span v-for="[key, label] in legend" :key="key" class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full" :class="dot[key]" />{{ label }}</span>
        </div>

        <div v-if="loading" class="absolute inset-0 flex items-center justify-center text-sm text-muted">
            <span class="flex items-center gap-2"><UiIcon name="rotate-3d" class="animate-spin" />{{ t('Loading the 3D view…') }}</span>
        </div>
    </div>
</template>
