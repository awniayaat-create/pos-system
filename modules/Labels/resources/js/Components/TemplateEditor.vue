<script setup>
import { computed, reactive, ref, watch } from 'vue';
import axios from 'axios';
import { UiButton, UiIcon, UiInput, UiModal, UiSelect, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import LabelCanvas from './LabelCanvas.vue';

// Size, layout and fields of a label, with the label drawn live as it will print.
const open = defineModel({ type: Boolean });
const props = defineProps({ template: Object, item: Function, printers: Array });
const emit = defineEmits(['saved', 'deleted']);
const { t } = useTrans();

const blank = () => ({ id: null, name: '', media: 'roll', width_mm: 40, height_mm: 30, gap_mm: 2, columns: 3, rows: 7, margin_top_mm: 0, margin_start_mm: 0, spacing_x_mm: 0, spacing_y_mm: 0, printer: '', is_default: false, design: null });
const form = reactive(blank());
const errors = ref({});
const busy = ref(false);
watch(open, (v) => {
    if (!v) return;
    errors.value = {};
    const source = props.template ? JSON.parse(JSON.stringify(props.template)) : null;
    Object.assign(form, blank(), source ?? {}, { printer: source?.printer ?? '' });
    form.design ??= JSON.parse(JSON.stringify(props.template?.design ?? defaultsFor('standard')));
});

const layouts = computed(() => [
    { key: 'standard', label: t('Price sticker'), icon: 'tags' },
    { key: 'price', label: t('Big price'), icon: 'badge-percent' },
    { key: 'shelf', label: t('Shelf label'), icon: 'layout-grid' },
    { key: 'small', label: t('Tiny label'), icon: 'hash' },
    { key: 'weighed', label: t('Weighed goods'), icon: 'scale' },
    { key: 'tag', label: t('Clothing tag'), icon: 'ticket' },
]);
const fieldList = computed(() => [
    ['shop', t('Shop name')], ['name', t('Product name')], ['name_alt', t('Second name')], ['variant', t('Variant')],
    ['category', t('Category')], ['price', t('Price')], ['old_price', t('Price before offer')], ['usd', t('Price in dollars')],
    ['barcode', t('Barcode')], ['barcode_text', t('Barcode digits')], ['sku', t('SKU')], ['unit', t('Unit')],
    ['date', t('Date')], ['text', t('Custom text')],
]);
const ON = {
    standard: ['shop', 'name', 'variant', 'price', 'old_price', 'barcode', 'barcode_text'],
    price: ['name', 'price', 'old_price', 'barcode'],
    shelf: ['name', 'name_alt', 'variant', 'price', 'old_price', 'usd', 'barcode', 'barcode_text', 'unit', 'sku'],
    small: ['name', 'price', 'barcode'],
    weighed: ['shop', 'name', 'price', 'barcode', 'barcode_text', 'unit', 'date'],
    tag: ['shop', 'name', 'variant', 'price', 'old_price', 'barcode', 'barcode_text', 'sku'],
};
function defaultsFor(layout) {
    return {
        layout,
        fields: Object.fromEntries(fieldList.value.map(([k]) => [k, ON[layout].includes(k)])),
        symbology: 'auto', font: 1, border: layout === 'shelf', currency: true, text: '', date_label: layout === 'weighed' ? 'Packed on' : 'Expiry',
    };
}
function pickLayout(key) {
    const keep = { symbology: form.design.symbology, font: form.design.font, currency: form.design.currency, text: form.design.text };
    form.design = { ...defaultsFor(key), ...keep };
}

const sizes = [[40, 30], [50, 30], [30, 20], [50, 25], [60, 40], [35, 55], [58, 40], [100, 50]];
const sheets = computed(() => [
    { label: t('A4 · 21 stickers (70×42.4)'), v: { width_mm: 70, height_mm: 42.4, columns: 3, rows: 7, margin_top_mm: 0, margin_start_mm: 0, spacing_x_mm: 0, spacing_y_mm: 0 } },
    { label: t('A4 · 24 stickers (70×37)'), v: { width_mm: 70, height_mm: 37, columns: 3, rows: 8, margin_top_mm: 0.5, margin_start_mm: 0, spacing_x_mm: 0, spacing_y_mm: 0 } },
    { label: t('A4 · 40 stickers (52.5×29.7)'), v: { width_mm: 52.5, height_mm: 29.7, columns: 4, rows: 10, margin_top_mm: 0, margin_start_mm: 0, spacing_x_mm: 0, spacing_y_mm: 0 } },
    { label: t('A4 · 65 stickers (38.1×21.2)'), v: { width_mm: 38.1, height_mm: 21.2, columns: 5, rows: 13, margin_top_mm: 10.7, margin_start_mm: 4.7, spacing_x_mm: 2.5, spacing_y_mm: 0 } },
]);
const preview = computed(() => ({ ...form, width_mm: Number(form.width_mm) || 10, height_mm: Number(form.height_mm) || 10 }));
const scale = computed(() => Math.min(8, 300 / preview.value.width_mm, 260 / preview.value.height_mm));
const symbologies = computed(() => [{ value: 'auto', label: t('Automatic (EAN-13 or Code 128)') }, { value: 'ean13', label: 'EAN-13' }, { value: 'ean8', label: 'EAN-8' }, { value: 'code128', label: 'Code 128' }, { value: 'qr', label: t('QR code') }]);
const dateLabels = computed(() => [{ value: 'Expiry', label: t('Expiry') }, { value: 'Packed on', label: t('Packed on') }, { value: 'Best before', label: t('Best before') }, { value: 'Made on', label: t('Made on') }]);

async function save() {
    busy.value = true;
    errors.value = {};
    try {
        const body = { ...form, printer: form.printer || null };
        const { data } = form.id ? await axios.put(route('admin.labels.templates.update', form.id), body) : await axios.post(route('admin.labels.templates.store'), body);
        emit('saved', data.template);
        open.value = false;
    } catch (e) {
        errors.value = Object.fromEntries(Object.entries(e.response?.data?.errors ?? { name: [e.response?.data?.message ?? e.message] }).map(([k, v]) => [k, v[0]]));
    } finally {
        busy.value = false;
    }
}
async function remove() {
    busy.value = true;
    try {
        await axios.delete(route('admin.labels.templates.destroy', form.id));
        emit('deleted', form.id);
        open.value = false;
    } catch (e) {
        errors.value = { name: e.response?.data?.message ?? e.message };
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal v-model="open" size="xl" :title="form.id ? t('Edit label template') : t('New label template')">
        <div v-if="form.design" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
            <div class="space-y-5">
                <UiInput v-model="form.name" :label="t('Name')" :error="errors.name" :placeholder="t('e.g. Price sticker 40×30')" />

                <div>
                    <div class="mb-1.5 text-sm font-medium text-ink">{{ t('Printed on') }}</div>
                    <div class="grid grid-cols-2 gap-2">
                        <button v-for="m in [['roll', 'printer', t('Label printer roll'), t('Xprinter, TSC, Zebra…')], ['sheet', 'file-text', t('A4 sticker sheet'), t('Any office printer')]]" :key="m[0]" type="button"
                            class="flex items-center gap-3 rounded-control border p-3 text-start transition" :class="form.media === m[0] ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-line hover:border-ink/30'" @click="form.media = m[0]">
                            <UiIcon :name="m[1]" class="size-5 text-primary" />
                            <span><span class="block text-sm font-medium">{{ m[2] }}</span><span class="block text-xs text-muted">{{ m[3] }}</span></span>
                        </button>
                    </div>
                </div>

                <div v-if="form.media === 'roll'" class="space-y-3">
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="s in sizes" :key="s.join()" type="button" class="num rounded-full border px-3 py-1 text-xs transition"
                            :class="+form.width_mm === s[0] && +form.height_mm === s[1] ? 'border-primary bg-primary text-primary-fg' : 'border-line hover:border-ink/30'" @click="(form.width_mm = s[0]), (form.height_mm = s[1])">{{ s[0] }}×{{ s[1] }}</button>
                    </div>
                    <div class="grid grid-cols-3 gap-3">
                        <UiInput v-model.number="form.width_mm" type="number" step="0.5" :label="t('Width (mm)')" :error="errors.width_mm" />
                        <UiInput v-model.number="form.height_mm" type="number" step="0.5" :label="t('Height (mm)')" :error="errors.height_mm" />
                        <UiInput v-model.number="form.gap_mm" type="number" step="0.5" :label="t('Gap (mm)')" />
                    </div>
                    <UiSelect v-if="printers?.length" v-model="form.printer" :label="t('Label printer on the bridge')" :options="[{ value: '', label: t('Ask when printing') }, ...printers.map((p) => ({ value: p, label: p }))]" />
                    <UiInput v-else v-model="form.printer" :label="t('Label printer on the bridge')" :hint="t('Its name in bridge.toml, such as labels. Empty: the print dialog.')" :error="errors.printer" dir="ltr" />
                </div>

                <div v-else class="space-y-3">
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="s in sheets" :key="s.label" type="button" class="rounded-full border border-line px-3 py-1 text-xs hover:border-ink/30" @click="Object.assign(form, s.v)">{{ s.label }}</button>
                    </div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <UiInput v-model.number="form.width_mm" type="number" step="0.1" :label="t('Width (mm)')" :error="errors.width_mm" />
                        <UiInput v-model.number="form.height_mm" type="number" step="0.1" :label="t('Height (mm)')" :error="errors.height_mm" />
                        <UiInput v-model.number="form.columns" type="number" :label="t('Columns')" :error="errors.columns" />
                        <UiInput v-model.number="form.rows" type="number" :label="t('Rows')" :error="errors.rows" />
                        <UiInput v-model.number="form.margin_top_mm" type="number" step="0.1" :label="t('Top margin')" />
                        <UiInput v-model.number="form.margin_start_mm" type="number" step="0.1" :label="t('Left margin')" />
                        <UiInput v-model.number="form.spacing_x_mm" type="number" step="0.1" :label="t('Space between columns')" />
                        <UiInput v-model.number="form.spacing_y_mm" type="number" step="0.1" :label="t('Space between rows')" />
                    </div>
                </div>

                <div>
                    <div class="mb-1.5 text-sm font-medium text-ink">{{ t('Layout') }}</div>
                    <div class="grid grid-cols-3 gap-2">
                        <button v-for="l in layouts" :key="l.key" type="button" class="flex flex-col items-center gap-1 rounded-control border p-2.5 text-xs transition"
                            :class="form.design.layout === l.key ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-line hover:border-ink/30'" @click="pickLayout(l.key)">
                            <UiIcon :name="l.icon" class="size-5 text-primary" />{{ l.label }}
                        </button>
                    </div>
                </div>

                <div>
                    <div class="mb-1.5 text-sm font-medium text-ink">{{ t('Show on the label') }}</div>
                    <div class="flex flex-wrap gap-1.5">
                        <button v-for="[k, label] in fieldList" :key="k" type="button" class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs transition"
                            :class="form.design.fields[k] ? 'border-primary bg-primary/10 text-primary' : 'border-line text-muted hover:border-ink/30'" @click="form.design.fields[k] = !form.design.fields[k]">
                            <UiIcon v-if="form.design.fields[k]" name="check" class="size-3" />{{ label }}
                        </button>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <UiSelect v-model="form.design.symbology" :label="t('Barcode type')" :options="symbologies" />
                    <label class="block">
                        <span class="mb-1.5 block text-sm font-medium text-ink">{{ t('Text size') }} <span class="num text-muted">{{ Math.round(form.design.font * 100) }}%</span></span>
                        <input v-model.number="form.design.font" type="range" min="0.6" max="1.6" step="0.05" class="w-full accent-[rgb(var(--color-primary))]" />
                    </label>
                    <UiInput v-if="form.design.fields.text" v-model="form.design.text" :label="t('Custom text')" :placeholder="t('e.g. Prices include tax')" />
                    <UiSelect v-if="form.design.fields.date" v-model="form.design.date_label" :label="t('Date means')" :options="dateLabels" />
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <UiToggle v-model="form.design.border" :label="t('Frame')" />
                    <UiToggle v-model="form.design.currency" :label="t('Currency name')" />
                    <UiToggle v-model="form.is_default" :label="t('Default')" />
                </div>
            </div>

            <div class="lg:sticky lg:top-0 lg:self-start">
                <div class="flex min-h-64 items-center justify-center rounded-card bg-[repeating-conic-gradient(rgb(var(--color-ink)/.04)_0_25%,transparent_0_50%)] bg-[length:16px_16px] p-6">
                    <LabelCanvas :template="preview" :item="item(preview)" :scale="scale" />
                </div>
                <p class="num mt-2 text-center text-xs text-muted">{{ form.width_mm }} × {{ form.height_mm }} {{ t('mm') }}<template v-if="form.media === 'sheet'"> · {{ form.columns * form.rows }} {{ t('per sheet') }}</template></p>
            </div>
        </div>

        <template #footer>
            <div class="flex w-full items-center gap-2">
                <UiButton v-if="form.id" variant="ghost" icon="trash-2" class="text-danger" :disabled="busy" @click="remove">{{ t('Delete') }}</UiButton>
                <span class="flex-1" />
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton icon="save" :loading="busy" @click="save">{{ t('Save') }}</UiButton>
            </div>
        </template>
    </UiModal>
</template>
