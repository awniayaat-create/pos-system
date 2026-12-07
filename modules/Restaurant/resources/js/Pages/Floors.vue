<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/**
 * Floor plans: drag tables and points of interest (entrance, kitchen…) on a
 * 24 × 16 grid, look at the result in 3D, then save the whole plan at once.
 */
const Floor3D = defineAsyncComponent(() => import('../Components/Floor3D.vue'));
const MARKERS = {
    entrance: { icon: 'door-open', label: 'Entrance', w: 3, h: 1 },
    kitchen: { icon: 'chef-hat', label: 'Kitchen', w: 4, h: 2 },
    cashier: { icon: 'store', label: 'Cashier', w: 3, h: 2 },
    bar: { icon: 'utensils', label: 'Bar', w: 5, h: 1 },
    restroom: { icon: 'users', label: 'Restrooms', w: 2, h: 2 },
    plant: { icon: 'sparkles', label: 'Plant', w: 1, h: 1 },
};
const props = defineProps({ floors: Array, registers: Array });
const { t } = useTrans();
const COLS = 24;
const ROWS = 16;

const floorId = ref(props.floors[0]?.id ?? null);
const floor = computed(() => props.floors.find((f) => f.id === floorId.value) ?? null);
const tables = ref([]);
const markers = ref([]);
const preview = ref('2d'); // 2d | 3d
const selected = ref(null);
const dirty = ref(false);
const saving = ref(false);
let tempId = 0;

function load() {
    tables.value = (floor.value?.tables ?? []).filter((x) => x.is_active !== false).map((x) => ({ ...x }));
    markers.value = (floor.value?.markers ?? []).map((m) => ({ ...m, key: `m-${++tempId}` }));
    selected.value = null;
    dirty.value = false;
}
watch(floor, load, { immediate: true });
watch(() => props.floors, () => {
    if (!props.floors.some((f) => f.id === floorId.value)) floorId.value = props.floors[0]?.id ?? null;
    load();
});

const current = computed(() => tables.value.find((x) => x.key === selected.value || x.id === selected.value) ?? null);
const currentMarker = computed(() => markers.value.find((m) => m.key === selected.value) ?? null);
const keyOf = (x) => x.id ?? x.key;

function overlaps(a, b) {
    return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
}
function pickFloor(id) {
    if (id !== floorId.value && (!dirty.value || confirm(t('Discard the unsaved changes?')))) floorId.value = id;
}
/** The first free spot of this size, or null when the floor is full. */
function freeSpot(size) {
    const taken = [...tables.value, ...markers.value];
    for (let y = 0; y <= ROWS - size.h; y++) {
        for (let x = 0; x <= COLS - size.w; x++) {
            const spot = { x, y, ...size };
            if (!taken.some((o) => overlaps(spot, o))) return spot;
        }
    }
    return null;
}
function addTable(shape = 'square') {
    const spot = freeSpot({ w: 3, h: 3 });
    if (!spot) return;
    const n = tables.value.length + 1;
    const table = { id: null, key: `new-${++tempId}`, name: `T${n}`, seats: 4, shape, ...spot };
    tables.value.push(table);
    selected.value = table.key;
    dirty.value = true;
}
function addMarker(type) {
    const def = MARKERS[type];
    const spot = freeSpot({ w: def.w, h: def.h }) ?? freeSpot({ w: 1, h: 1 });
    if (!spot) return;
    const marker = { key: `m-${++tempId}`, type, label: null, ...spot };
    markers.value.push(marker);
    selected.value = marker.key;
    dirty.value = true;
}
function removeTable() {
    tables.value = tables.value.filter((x) => keyOf(x) !== selected.value);
    markers.value = markers.value.filter((x) => x.key !== selected.value);
    selected.value = null;
    dirty.value = true;
}
function clamp(table) {
    const max = table.type ? 12 : 8;
    table.w = Math.min(max, Math.max(1, Number(table.w) || 1));
    table.h = Math.min(8, Math.max(1, Number(table.h) || 1));
    table.x = Math.min(COLS - table.w, Math.max(0, table.x));
    table.y = Math.min(ROWS - table.h, Math.max(0, table.y));
    dirty.value = true;
}

// Dragging: the pointer's cell, measured from the inline start (the right side in Arabic).
const board = ref(null);
let drag = null;
function cellAt(e) {
    const r = board.value.getBoundingClientRect();
    const rtl = getComputedStyle(board.value).direction === 'rtl';
    const fx = rtl ? (r.right - e.clientX) / r.width : (e.clientX - r.left) / r.width;
    return { x: fx * COLS, y: ((e.clientY - r.top) / r.height) * ROWS };
}
function startDrag(e, table) {
    selected.value = keyOf(table);
    const c = cellAt(e);
    drag = { table, dx: c.x - table.x, dy: c.y - table.y, resize: e.target.dataset.handle === 'resize' };
    e.target.setPointerCapture?.(e.pointerId);
}
function moveDrag(e) {
    if (!drag) return;
    const c = cellAt(e);
    const tb = drag.table;
    if (drag.resize) {
        tb.w = Math.round(c.x - tb.x) || 1;
        tb.h = Math.round(c.y - tb.y) || 1;
    } else {
        tb.x = Math.round(c.x - drag.dx);
        tb.y = Math.round(c.y - drag.dy);
    }
    clamp(tb);
}
function endDrag() {
    drag = null;
}

function saveLayout() {
    saving.value = true;
    router.put(route('admin.restaurant.floors.layout', floorId.value), {
        tables: tables.value.map(({ id, name, seats, shape, x, y, w, h }) => ({ id, name, seats: Number(seats), shape, x, y, w, h, is_active: true })),
        markers: markers.value.map(({ type, label, x, y, w, h }) => ({ type, label: label || null, x, y, w, h })),
    }, { preserveScroll: true, onFinish: () => (saving.value = false), onSuccess: () => (dirty.value = false) });
}

// Floors themselves.
const floorModal = ref(false);
const editingFloor = ref(null);
const floorForm = useForm({ name: '', pos_config_id: '' });
const registerOptions = computed(() => [{ value: '', label: t('Every register') }, ...props.registers]);
function editFloor(f = null) {
    editingFloor.value = f;
    floorForm.clearErrors();
    floorForm.name = f?.name ?? '';
    floorForm.pos_config_id = f?.pos_config_id ?? '';
    floorModal.value = true;
}
function saveFloor() {
    floorForm.transform((d) => ({ ...d, pos_config_id: d.pos_config_id || null }));
    const opts = { preserveScroll: true, onSuccess: () => {
        floorModal.value = false;
        if (!editingFloor.value) floorId.value = props.floors[props.floors.length - 1]?.id ?? null;
    } };
    editingFloor.value ? floorForm.put(route('admin.restaurant.floors.update', editingFloor.value.id), opts) : floorForm.post(route('admin.restaurant.floors.store'), opts);
}
function deleteFloor() {
    if (confirm(t('Delete this floor and its tables?'))) router.delete(route('admin.restaurant.floors.destroy', editingFloor.value.id), { onSuccess: () => (floorModal.value = false) });
}
</script>

<template>
    <Head :title="t('Floors and tables')" />
    <AdminLayout :title="t('Floors and tables')">
        <UiPageHeader :title="t('Floors and tables')" :description="t('Draw each hall as the staff see it. Drag a table to move it, and its corner to resize it.')">
            <UiButton variant="secondary" icon="plus" @click="editFloor()">{{ t('New floor') }}</UiButton>
        </UiPageHeader>

        <UiCard v-if="!floors.length">
            <UiEmptyState icon="armchair" :title="t('No floors yet')" :description="t('Add a floor, for example Main hall or Terrace, then place its tables.')">
                <UiButton icon="plus" @click="editFloor()">{{ t('New floor') }}</UiButton>
            </UiEmptyState>
        </UiCard>

        <template v-else>
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button
                    v-for="f in floors" :key="f.id" type="button"
                    class="min-h-touch rounded-control border px-4 text-sm font-medium"
                    :class="f.id === floorId ? 'border-primary bg-primary/10 text-primary' : 'border-line bg-surface'"
                    @click="pickFloor(f.id)"
                >{{ f.name }}</button>
                <UiButton variant="ghost" size="sm" icon="pencil" @click="editFloor(floor)">{{ t('Rename') }}</UiButton>
            </div>

            <div class="grid gap-4 lg:grid-cols-[1fr_18rem]">
                <UiCard :padded="false" class="p-3">
                    <div class="mb-3 inline-flex rounded-control bg-surface-2 p-1">
                        <button
                            v-for="[value, label, icon] in [['2d', t('Flat plan'), 'layout-grid'], ['3d', t('3D preview'), 'box']]"
                            :key="value"
                            type="button"
                            class="flex items-center gap-1.5 rounded-control px-3 py-1.5 text-sm font-medium"
                            :class="preview === value ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'"
                            @click="preview = value"
                        ><UiIcon :name="icon" :size="15" />{{ label }}</button>
                    </div>
                    <div v-if="preview === '3d'" class="relative w-full" style="aspect-ratio: 3 / 2">
                        <Floor3D :tables="tables.map((x) => ({ ...x, id: keyOf(x) }))" :markers="markers" :show-states="false" :selected="selected" @tap="selected = $event.id" @unsupported="preview = '2d'" />
                    </div>
                    <div
                        v-else
                        ref="board"
                        class="relative w-full touch-none select-none overflow-hidden rounded-card border border-line bg-surface-2"
                        style="aspect-ratio: 24 / 16; background-image: linear-gradient(to right, rgb(var(--color-border) / .5) 1px, transparent 1px), linear-gradient(to bottom, rgb(var(--color-border) / .5) 1px, transparent 1px); background-size: calc(100% / 24) calc(100% / 16);"
                        @pointermove="moveDrag" @pointerup="endDrag" @pointercancel="endDrag"
                        @pointerdown.self="selected = null"
                    >
                        <div
                            v-for="table in tables" :key="keyOf(table)"
                            class="absolute flex cursor-grab flex-col items-center justify-center border-2 bg-surface text-center active:cursor-grabbing"
                            :class="[table.shape === 'round' ? 'rounded-full' : 'rounded-card', keyOf(table) === selected ? 'border-primary ring-2 ring-primary/30' : 'border-line']"
                            :style="{ insetInlineStart: `${(table.x / 24) * 100}%`, top: `${(table.y / 16) * 100}%`, width: `${(table.w / 24) * 100}%`, height: `${(table.h / 16) * 100}%` }"
                            @pointerdown="startDrag($event, table)"
                        >
                            <span class="pointer-events-none text-sm font-semibold">{{ table.name }}</span>
                            <span class="num pointer-events-none text-[11px] text-muted">{{ table.seats }} {{ t('seats') }}</span>
                            <span v-if="keyOf(table) === selected" data-handle="resize" class="absolute -bottom-1 -end-1 h-4 w-4 cursor-nwse-resize rounded-sm border-2 border-primary bg-surface" />
                        </div>
                        <div
                            v-for="m in markers" :key="m.key"
                            class="absolute flex cursor-grab items-center justify-center gap-1 rounded-control border-2 border-dashed bg-surface-2/90 text-center text-muted active:cursor-grabbing"
                            :class="m.key === selected ? 'border-primary text-primary ring-2 ring-primary/30' : 'border-line'"
                            :style="{ insetInlineStart: `${(m.x / 24) * 100}%`, top: `${(m.y / 16) * 100}%`, width: `${(m.w / 24) * 100}%`, height: `${(m.h / 16) * 100}%` }"
                            @pointerdown="startDrag($event, m)"
                        >
                            <UiIcon :name="MARKERS[m.type]?.icon ?? 'map-pin'" :size="14" class="pointer-events-none" />
                            <span v-if="m.w > 1" class="pointer-events-none truncate text-[11px] font-medium">{{ m.label || t(MARKERS[m.type]?.label ?? m.type) }}</span>
                            <span v-if="m.key === selected" data-handle="resize" class="absolute -bottom-1 -end-1 h-4 w-4 cursor-nwse-resize rounded-sm border-2 border-primary bg-surface" />
                        </div>
                    </div>
                </UiCard>

                <div class="space-y-4">
                    <UiCard>
                        <div class="grid gap-2">
                            <UiButton variant="secondary" icon="plus" @click="addTable('square')">{{ t('Square table') }}</UiButton>
                            <UiButton variant="secondary" icon="plus" @click="addTable('round')">{{ t('Round table') }}</UiButton>
                        </div>
                    </UiCard>
                    <UiCard>
                        <h3 class="mb-2 text-sm font-semibold">{{ t('Points of interest') }}</h3>
                        <p class="mb-3 text-xs text-muted">{{ t('They show as markers in the 3D view, so new staff find their way.') }}</p>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="(def, type) in MARKERS" :key="type" type="button"
                                class="flex flex-col items-center gap-1 rounded-control border border-line p-2 text-[11px] font-medium text-muted hover:border-primary hover:text-primary"
                                @click="addMarker(type)"
                            ><UiIcon :name="def.icon" :size="16" />{{ t(def.label) }}</button>
                        </div>
                    </UiCard>
                    <UiCard v-if="currentMarker">
                        <div class="space-y-3">
                            <UiSelect v-model="currentMarker.type" :label="t('Type')" :options="Object.fromEntries(Object.entries(MARKERS).map(([k, d]) => [k, t(d.label)]))" @change="dirty = true" />
                            <UiInput v-model="currentMarker.label" :label="t('Label (optional)')" maxlength="40" @input="dirty = true" />
                            <div class="grid grid-cols-2 gap-2">
                                <UiInput v-model.number="currentMarker.w" type="number" min="1" max="12" :label="t('Width')" @change="clamp(currentMarker)" />
                                <UiInput v-model.number="currentMarker.h" type="number" min="1" max="8" :label="t('Height')" @change="clamp(currentMarker)" />
                            </div>
                            <UiButton variant="ghost" class="w-full text-danger" icon="trash-2" @click="removeTable">{{ t('Remove') }}</UiButton>
                        </div>
                    </UiCard>
                    <UiCard v-if="current">
                        <div class="space-y-3">
                            <UiInput v-model="current.name" :label="t('Table name')" @input="dirty = true" />
                            <UiInput v-model.number="current.seats" type="number" min="1" :label="t('Seats')" @input="dirty = true" />
                            <UiSelect v-model="current.shape" :label="t('Shape')" :options="{ square: t('Square'), round: t('Round') }" @change="dirty = true" />
                            <div class="grid grid-cols-2 gap-2">
                                <UiInput v-model.number="current.w" type="number" min="1" max="8" :label="t('Width')" @change="clamp(current)" />
                                <UiInput v-model.number="current.h" type="number" min="1" max="8" :label="t('Height')" @change="clamp(current)" />
                            </div>
                            <UiButton variant="ghost" class="w-full text-danger" icon="trash-2" @click="removeTable">{{ t('Remove table') }}</UiButton>
                        </div>
                    </UiCard>
                    <p v-else-if="!currentMarker" class="px-1 text-sm text-muted">{{ t('Select a table to change its name, seats or shape.') }}</p>
                    <UiButton class="w-full" icon="save" :disabled="!dirty" :loading="saving" @click="saveLayout">{{ t('Save floor plan') }}</UiButton>
                </div>
            </div>
        </template>

        <UiModal v-model="floorModal" :title="editingFloor ? t('Edit floor') : t('New floor')">
            <form id="floor-form" class="space-y-5" @submit.prevent="saveFloor">
                <UiInput v-model="floorForm.name" :label="t('Name')" :error="floorForm.errors.name" required />
                <UiSelect v-model="floorForm.pos_config_id" :label="t('Register')" :options="registerOptions" />
                <p class="-mt-3 text-xs text-muted">{{ t('Which cashier screen shows this floor.') }}</p>
            </form>
            <template #footer>
                <UiButton v-if="editingFloor" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="deleteFloor">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="floorModal = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="floor-form" :loading="floorForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
