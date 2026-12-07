<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { KINDS, bayCount } from '../store-layout';

/**
 * Shelves & locations: draw each area of the shop (fixtures dragged on a
 * grid, turned to face the aisle), put products on their levels and places,
 * check it in 3D, then save the whole area at once.
 */
const Store3D = defineAsyncComponent(() => import('../Components/Store3D.vue'));
const props = defineProps({ map: Object, kinds: Array });
const { t } = useTrans();

const areaId = ref(props.map.areas[0]?.id ?? null);
const area = computed(() => props.map.areas.find((a) => a.id === areaId.value) ?? null);
const fixtures = ref([]);
const products = ref({});
const selected = ref(null);
const slotAt = ref(null); // { level, position } being filled
const preview = ref('2d');
const dirty = ref(false);
const saving = ref(false);
let temp = 0;

function load() {
    fixtures.value = (area.value?.fixtures ?? []).map((f) => ({ ...f, key: f.id ?? `n${++temp}`, slots: f.slots.map((s) => ({ ...s })) }));
    products.value = { ...props.map.products };
    selected.value = null;
    slotAt.value = null;
    dirty.value = false;
}
watch(area, load, { immediate: true });
watch(() => props.map, load);

const current = computed(() => fixtures.value.find((f) => f.key === selected.value) ?? null);
const cols = computed(() => area.value?.cols ?? 30);
const rows = computed(() => area.value?.rows ?? 20);

function overlaps(a, b) {
    return a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
}
function nextCode(kind) {
    const prefix = { shelf: 'A', wall: 'W', fridge: 'F', freezer: 'Z', table: 'T', pallet: 'P', checkout: 'C', entrance: '' }[kind];
    if (!prefix) return t(KINDS[kind].label);
    let n = 1;
    while (fixtures.value.some((f) => f.code === `${prefix}${n}`)) n++;
    return `${prefix}${n}`;
}
function add(kind) {
    const def = KINDS[kind];
    for (let y = 0; y <= rows.value - def.size.h; y++) {
        for (let x = 0; x <= cols.value - def.size.w; x++) {
            const spot = { x, y, ...def.size };
            if (!fixtures.value.some((o) => overlaps(spot, o))) {
                const f = { id: null, key: `n${++temp}`, code: nextCode(kind), kind, rotation: 0, levels: def.levels, bays: 0, slots: [], ...spot };
                fixtures.value.push(f);
                selected.value = f.key;
                dirty.value = true;
                return;
            }
        }
    }
}
function remove() {
    fixtures.value = fixtures.value.filter((f) => f.key !== selected.value);
    selected.value = null;
    dirty.value = true;
}
function clamp(f) {
    f.w = Math.min(30, Math.max(1, Number(f.w) || 1));
    f.h = Math.min(30, Math.max(1, Number(f.h) || 1));
    f.x = Math.min(cols.value - f.w, Math.max(0, f.x));
    f.y = Math.min(rows.value - f.h, Math.max(0, f.y));
    f.levels = Math.min(8, Math.max(1, Number(f.levels) || 1));
    // Places that no longer exist on the fixture are dropped.
    const bays = bayCount({ ...f, bay_count: 0 });
    f.slots = f.slots.filter((s) => s.level <= f.levels && s.position <= bays);
    dirty.value = true;
}
/** A quarter turn: the footprint turns with it. */
function turn(f) {
    f.rotation = (f.rotation + 90) % 360;
    [f.w, f.h] = [f.h, f.w];
    clamp(f);
}

// ---- dragging on the plan (cells measured from the inline start) ----
const board = ref(null);
let drag = null;
function cellAt(e) {
    const r = board.value.getBoundingClientRect();
    const rtl = getComputedStyle(board.value).direction === 'rtl';
    const fx = rtl ? (r.right - e.clientX) / r.width : (e.clientX - r.left) / r.width;
    return { x: fx * cols.value, y: ((e.clientY - r.top) / r.height) * rows.value };
}
function startDrag(e, f) {
    selected.value = f.key;
    slotAt.value = null;
    const c = cellAt(e);
    drag = { f, dx: c.x - f.x, dy: c.y - f.y, resize: e.target.dataset.handle === 'resize' };
    e.target.setPointerCapture?.(e.pointerId);
}
function moveDrag(e) {
    if (!drag) return;
    const c = cellAt(e);
    const f = drag.f;
    if (drag.resize) {
        f.w = Math.round(c.x - f.x) || 1;
        f.h = Math.round(c.y - f.y) || 1;
    } else {
        f.x = Math.round(c.x - drag.dx);
        f.y = Math.round(c.y - drag.dy);
    }
    clamp(f);
}
const endDrag = () => (drag = null);
/** Which side of the box is the front, as a CSS border on the plan. */
const frontBorder = (f) => ({ 0: 'border-b-4', 90: 'border-e-4', 180: 'border-t-4', 270: 'border-s-4' })[f.rotation];

// ---- products on the selected fixture ----
const grid = computed(() => {
    const f = current.value;
    if (!f || !KINDS[f.kind]?.storage) return [];
    const bays = bayCount({ ...f, bay_count: 0 });
    return Array.from({ length: f.levels }, (_, i) => f.levels - i).map((level) => ({
        level,
        places: Array.from({ length: bays }, (_, p) => ({ level, position: p + 1, slot: f.slots.find((s) => s.level === level && s.position === p + 1) ?? null })),
    }));
});
const slot = computed(() => current.value?.slots.find((s) => s.level === slotAt.value?.level && s.position === slotAt.value?.position) ?? null);
const query = ref('');
const found = ref([]);
let timer;
watch(query, (q) => {
    clearTimeout(timer);
    if (q.trim().length < 2) return (found.value = []);
    timer = setTimeout(async () => {
        found.value = (await axios.get(route('storemap.find'), { params: { q: q.trim() } })).data.products;
    }, 250);
});
function place(p) {
    const f = current.value;
    products.value[p.id] = p;
    f.slots = f.slots.filter((s) => !(s.level === slotAt.value.level && s.position === slotAt.value.position));
    f.slots.push({ id: null, product_id: p.id, level: slotAt.value.level, position: slotAt.value.position, min_quantity: null, low: false });
    query.value = '';
    found.value = [];
    // Straight on to the next place, like filling a real shelf.
    const bays = bayCount({ ...f, bay_count: 0 });
    slotAt.value = slotAt.value.position < bays ? { level: slotAt.value.level, position: slotAt.value.position + 1 } : null;
    dirty.value = true;
}
function clearSlot() {
    const f = current.value;
    f.slots = f.slots.filter((s) => s !== slot.value);
    dirty.value = true;
}

function save() {
    saving.value = true;
    router.put(route('admin.storemap.areas.layout', areaId.value), {
        fixtures: fixtures.value.map((f) => ({
            id: f.id, code: f.code, kind: f.kind, x: f.x, y: f.y, w: f.w, h: f.h, rotation: f.rotation, levels: Number(f.levels), bays: Number(f.bays) || 0,
            slots: f.slots.map((s) => ({ product_id: s.product_id, level: s.level, position: s.position, min_quantity: s.min_quantity === '' ? null : s.min_quantity })),
        })),
    }, { preserveScroll: true, onFinish: () => (saving.value = false), onSuccess: () => (dirty.value = false) });
}

// ---- areas ----
const areaModal = ref(false);
const editing = ref(null);
const areaForm = useForm({ name: '', cols: 30, rows: 20 });
function editArea(a = null) {
    editing.value = a;
    areaForm.clearErrors();
    areaForm.name = a?.name ?? '';
    areaForm.cols = a?.cols ?? 30;
    areaForm.rows = a?.rows ?? 20;
    areaModal.value = true;
}
function saveArea() {
    const opts = { preserveScroll: true, onSuccess: () => {
        areaModal.value = false;
        if (!editing.value) areaId.value = props.map.areas.at(-1)?.id ?? null;
    } };
    editing.value ? areaForm.put(route('admin.storemap.areas.update', editing.value.id), opts) : areaForm.post(route('admin.storemap.areas.store'), opts);
}
function deleteArea() {
    if (confirm(t('Delete this area and everything on it?'))) router.delete(route('admin.storemap.areas.destroy', editing.value.id), { onSuccess: () => (areaModal.value = false) });
}
const preview3d = computed(() => ({ ...area.value, fixtures: fixtures.value.map((f) => ({ ...f, id: f.key, bay_count: bayCount({ ...f, bay_count: 0 }), slots: f.slots.map((s, i) => ({ ...s, id: s.id ?? `${f.key}-${i}` })) })) }));
const kindOptions = computed(() => Object.fromEntries(props.kinds.map((k) => [k, t(KINDS[k].label)])));
</script>

<template>
    <Head :title="t('Shelves & locations')" />
    <AdminLayout :title="t('Shelves & locations')">
        <UiPageHeader :title="t('Shelves & locations')" :description="t('Draw the shop as customers walk it, turn each fixture to face its aisle, then put every product in its place.')">
            <UiButton variant="secondary" icon="eye" @click="router.visit(route('storemap.show'))">{{ t('Open the map') }}</UiButton>
            <UiButton variant="secondary" icon="plus" @click="editArea()">{{ t('New area') }}</UiButton>
        </UiPageHeader>

        <UiCard v-if="!map.areas.length">
            <UiEmptyState icon="box" :title="t('No areas yet')" :description="t('Add an area, for example Sales floor or Back store, then place its shelves.')">
                <UiButton icon="plus" @click="editArea()">{{ t('New area') }}</UiButton>
            </UiEmptyState>
        </UiCard>

        <template v-else>
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button
                    v-for="a in map.areas" :key="a.id" type="button"
                    class="min-h-touch rounded-control border px-4 text-sm font-medium"
                    :class="a.id === areaId ? 'border-primary bg-primary/10 text-primary' : 'border-line bg-surface'"
                    @click="(!dirty || confirm(t('Discard the unsaved changes?'))) && (areaId = a.id)"
                >{{ a.name }}</button>
                <UiButton variant="ghost" size="sm" icon="pencil" @click="editArea(area)">{{ t('Edit') }}</UiButton>
            </div>

            <div class="grid gap-4 xl:grid-cols-[1fr_22rem]">
                <UiCard :padded="false" class="p-3">
                    <div class="mb-3 inline-flex rounded-control bg-surface-2 p-1">
                        <button
                            v-for="[value, label, icon] in [['2d', t('Flat plan'), 'layout-grid'], ['3d', t('3D preview'), 'box']]" :key="value" type="button"
                            class="flex items-center gap-1.5 rounded-control px-3 py-1.5 text-sm font-medium"
                            :class="preview === value ? 'bg-surface text-ink shadow-sm' : 'text-muted hover:text-ink'"
                            @click="preview = value"
                        ><UiIcon :name="icon" :size="15" />{{ label }}</button>
                    </div>
                    <div v-if="preview === '3d'" class="relative w-full" style="aspect-ratio: 3 / 2">
                        <Store3D :area="preview3d" :products="products" :selected="selected" :show-low="false" @pick-fixture="selected = $event.id" @pick-slot="selected = $event.fixture.id" @unsupported="preview = '2d'" />
                    </div>
                    <div
                        v-else
                        ref="board"
                        class="relative w-full touch-none select-none overflow-hidden rounded-card border border-line bg-surface-2"
                        :style="{ aspectRatio: `${cols} / ${rows}`, backgroundImage: 'linear-gradient(to right, rgb(var(--color-border) / .5) 1px, transparent 1px), linear-gradient(to bottom, rgb(var(--color-border) / .5) 1px, transparent 1px)', backgroundSize: `calc(100% / ${cols}) calc(100% / ${rows})` }"
                        @pointermove="moveDrag" @pointerup="endDrag" @pointercancel="endDrag"
                        @pointerdown.self="selected = null"
                    >
                        <div
                            v-for="f in fixtures" :key="f.key"
                            class="absolute flex cursor-grab items-center justify-center gap-1 overflow-hidden rounded-[4px] border-2 text-center active:cursor-grabbing"
                            :class="[frontBorder(f), f.key === selected ? 'border-primary bg-primary/15 text-primary' : KINDS[f.kind].storage ? 'border-ink/40 bg-surface' : 'border-dashed border-line bg-surface-2 text-muted']"
                            :style="{ insetInlineStart: `${(f.x / cols) * 100}%`, top: `${(f.y / rows) * 100}%`, width: `${(f.w / cols) * 100}%`, height: `${(f.h / rows) * 100}%` }"
                            @pointerdown="startDrag($event, f)"
                        >
                            <span class="num pointer-events-none truncate text-[11px] font-bold">{{ f.code }}</span>
                            <span v-if="f.slots.length" class="num pointer-events-none rounded-full bg-ink/10 px-1 text-[10px]">{{ f.slots.length }}</span>
                            <span v-if="f.key === selected" data-handle="resize" class="absolute bottom-0 end-0 h-3 w-3 cursor-nwse-resize rounded-sm border-2 border-primary bg-surface" />
                        </div>
                    </div>
                    <p class="mt-2 text-xs text-muted">{{ t('The thick edge of a fixture is its front, where the products face.') }}</p>
                </UiCard>

                <div class="space-y-4">
                    <UiCard>
                        <div class="grid grid-cols-4 gap-2">
                            <button
                                v-for="k in kinds" :key="k" type="button"
                                class="flex flex-col items-center gap-1 rounded-control border border-line p-2 text-[11px] font-medium text-muted hover:border-primary hover:text-primary"
                                @click="add(k)"
                            ><UiIcon :name="KINDS[k].icon" :size="16" />{{ t(KINDS[k].label) }}</button>
                        </div>
                    </UiCard>

                    <UiCard v-if="current">
                        <div class="space-y-3">
                            <div class="grid grid-cols-2 gap-2">
                                <UiInput v-model="current.code" :label="t('Code')" maxlength="20" @input="dirty = true" />
                                <UiSelect v-model="current.kind" :label="t('Type')" :options="kindOptions" @change="clamp(current)" />
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                <UiInput v-model.number="current.w" type="number" min="1" :label="t('Width')" @change="clamp(current)" />
                                <UiInput v-model.number="current.h" type="number" min="1" :label="t('Depth')" @change="clamp(current)" />
                                <UiInput v-if="KINDS[current.kind].storage" v-model.number="current.levels" type="number" min="1" max="8" :label="t('Levels')" @change="clamp(current)" />
                            </div>
                            <div class="flex items-center gap-2">
                                <UiButton size="sm" variant="secondary" icon="rotate-ccw" @click="turn(current)">{{ t('Turn') }}</UiButton>
                                <span class="text-xs text-muted">{{ t('Front') }}: {{ { 0: t('bottom'), 90: t('end side'), 180: t('top'), 270: t('start side') }[current.rotation] }}</span>
                                <UiButton size="sm" variant="ghost" class="ms-auto text-danger" icon="trash-2" @click="remove">{{ t('Remove') }}</UiButton>
                            </div>

                            <div v-if="grid.length" class="border-t border-line pt-3">
                                <h3 class="mb-2 text-sm font-semibold">{{ t('Products on it') }}</h3>
                                <div class="space-y-1 overflow-x-auto" dir="ltr">
                                    <div v-for="row in grid" :key="row.level" class="flex items-center gap-1" :dir="$page.props.app.dir">
                                        <span class="num w-5 shrink-0 text-center text-[10px] text-muted">{{ row.level }}</span>
                                        <button
                                            v-for="p in row.places" :key="p.position" type="button"
                                            class="h-9 min-w-9 flex-1 truncate rounded border px-1 text-[10px] leading-tight"
                                            :class="[slotAt?.level === p.level && slotAt?.position === p.position ? 'border-primary ring-2 ring-primary/30' : 'border-line', p.slot ? 'bg-primary/10 text-ink' : 'bg-surface-2 text-muted']"
                                            :title="p.slot ? products[p.slot.product_id]?.name : `${t('Level')} ${p.level} · ${p.position}`"
                                            @click="slotAt = { level: p.level, position: p.position }"
                                        >{{ p.slot ? products[p.slot.product_id]?.name : '+' }}</button>
                                    </div>
                                </div>
                                <div v-if="slotAt" class="mt-3 space-y-2 rounded-control bg-surface-2 p-2">
                                    <p class="num text-xs font-semibold">{{ current.code }} · {{ t('Level') }} {{ slotAt.level }} · {{ t('Place') }} {{ slotAt.position }}</p>
                                    <template v-if="slot">
                                        <p class="text-sm font-medium">{{ products[slot.product_id]?.name }}</p>
                                        <UiInput v-model="slot.min_quantity" type="number" min="0" step="any" :label="t('Refill below')" :placeholder="t('When empty')" @input="dirty = true" />
                                    </template>
                                    <input v-model="query" type="search" class="ui-field h-9" :placeholder="slot ? t('Replace with…') : t('Search a product or scan')" />
                                    <button v-for="p in found" :key="p.id" type="button" class="block w-full truncate rounded-control px-2 py-1.5 text-start text-sm hover:bg-surface" @click="place(p)">
                                        {{ p.name }} <span class="num text-xs text-muted">{{ p.sku }}</span>
                                    </button>
                                    <UiButton v-if="slot" size="sm" variant="ghost" class="text-danger" icon="x" @click="clearSlot">{{ t('Empty this place') }}</UiButton>
                                </div>
                            </div>
                        </div>
                    </UiCard>
                    <p v-else class="px-1 text-sm text-muted">{{ t('Select a fixture to name it, turn it, and put products on it.') }}</p>
                    <UiButton class="w-full" icon="save" :disabled="!dirty" :loading="saving" @click="save">{{ t('Save the area') }}</UiButton>
                </div>
            </div>
        </template>

        <UiModal v-model="areaModal" :title="editing ? t('Edit area') : t('New area')">
            <form id="area-form" class="space-y-4" @submit.prevent="saveArea">
                <UiInput v-model="areaForm.name" :label="t('Name')" :error="areaForm.errors.name" required />
                <div class="grid grid-cols-2 gap-3">
                    <UiInput v-model.number="areaForm.cols" type="number" min="6" max="80" :label="t('Width (cells of 50 cm)')" :error="areaForm.errors.cols" />
                    <UiInput v-model.number="areaForm.rows" type="number" min="6" max="60" :label="t('Depth (cells of 50 cm)')" :error="areaForm.errors.rows" />
                </div>
            </form>
            <template #footer>
                <UiButton v-if="editing" variant="ghost" class="me-auto text-danger" icon="trash-2" @click="deleteArea">{{ t('Delete') }}</UiButton>
                <UiButton variant="secondary" @click="areaModal = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="area-form" :loading="areaForm.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
