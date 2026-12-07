<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiPageHeader, UiSelect } from '@/ui/components';
import { useCan } from '@/Composables/useCan';
import { fromMajor, toMajor } from '@/pos-app/engine/money';
import { usePage } from '@inertiajs/vue3';
import { createBridge } from '@modules/Receipts/resources/js/bridge';
import LabelCanvas from '../Components/LabelCanvas.vue';
import SheetPicker from '../Components/SheetPicker.vue';
import TemplateEditor from '../Components/TemplateEditor.vue';
import { useLabelContext } from '../useLabelContext';
import { drawJobs, printBridge, printRoll, printSheets } from '../output';

const props = defineProps({ templates: Array, categories: Array, company: String, scale: Object, bridge: Object, canDesign: Boolean, initial: Array, usd: Object });
const { itemFor, sample, t } = useLabelContext(props);
const { can } = useCan();
const decimals = () => usePage().props.app?.currency?.decimals ?? 0;
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

// --- templates -------------------------------------------------------------
const templates = ref([...props.templates]);
const templateId = ref(Number(localStorage.getItem('nuqta.labels.template')) || null);
const template = computed(() => templates.value.find((x) => x.id === templateId.value) ?? templates.value.find((x) => x.is_default) ?? templates.value[0]);
watch(template, (tpl) => tpl && localStorage.setItem('nuqta.labels.template', tpl.id), { immediate: true });
const editing = ref(null);
const editorOpen = ref(false);
const edit = (tpl = null) => ((editing.value = tpl), (editorOpen.value = true));
function saved(tpl) {
    if (tpl.is_default) templates.value.forEach((x) => (x.is_default = false));
    const i = templates.value.findIndex((x) => x.id === tpl.id);
    i >= 0 ? templates.value.splice(i, 1, tpl) : templates.value.push(tpl);
    templateId.value = tpl.id;
    toast('success', t('Template saved.'));
}
function deleted(id) {
    templates.value = templates.value.filter((x) => x.id !== id);
    if (templateId.value === id) templateId.value = null;
}
const size = (tpl) => `${+tpl.width_mm}×${+tpl.height_mm}`;

// --- the queue (kept in this browser until printed or cleared) -------------
const KEY = 'nuqta.labels.queue';
const row = (product, quantity = 1) => ({ key: `${product.id}-${Math.random().toString(36).slice(2, 7)}`, product, quantity, old_price: '', date: '', grams: '' });
const queue = ref(props.initial?.length ? props.initial.map((x) => row(x.product, x.quantity)) : JSON.parse(localStorage.getItem(KEY) ?? '[]'));
watch(queue, (q) => localStorage.setItem(KEY, JSON.stringify(q)), { deep: true });
const selectedKey = ref(null);

function add(products, quantity = 1) {
    let added = 0;
    for (const p of products) {
        const existing = queue.value.find((r) => r.product.id === p.id && !r.product.weighable);
        if (existing) existing.quantity += quantity;
        else queue.value.push(row(p, quantity)), added++;
    }
    return added;
}
const remove = (r) => (queue.value = queue.value.filter((x) => x !== r));
const clear = () => ((queue.value = []), (selectedKey.value = null));
const totalLabels = computed(() => queue.value.reduce((s, r) => s + (Number(r.quantity) || 0), 0));
const noBarcode = computed(() => queue.value.filter((r) => !r.product.barcode && !(r.product.weighable && r.product.scale_code)));

// --- adding products: search/scan, a category, price changes ----------------
const search = ref('');
const results = ref([]);
let timer;
watch(search, (q) => {
    clearTimeout(timer);
    if (!q.trim()) return (results.value = []);
    timer = setTimeout(async () => {
        const { data } = await axios.get(route('admin.labels.products'), { params: { search: q.trim() } });
        if (search.value === q) results.value = data.products;
    }, 220);
});
async function enter() {
    const q = search.value.trim();
    if (!q) return;
    clearTimeout(timer);
    const { data } = await axios.get(route('admin.labels.products'), { params: { search: q } });
    // A scanned barcode or SKU adds straight away; scanning again adds one more label.
    const exact = data.products.find((p) => p.barcode === q || p.sku === q) ?? (data.products.length === 1 ? data.products[0] : null);
    if (exact) pick(exact);
    else results.value = data.products;
}
function pick(p) {
    add([p]);
    selectedKey.value = queue.value.find((r) => r.product.id === p.id)?.key;
    search.value = '';
    results.value = [];
}
const category = ref(null);
const since = ref(new Date(Date.now() - 7 * 864e5).toISOString().slice(0, 10));
const loading = ref('');
async function addFrom(kind) {
    loading.value = kind;
    try {
        const params = kind === 'category' ? { category: category.value } : { changed_since: since.value };
        const { data } = await axios.get(route('admin.labels.products'), { params });
        const n = add(data.products);
        toast(data.products.length ? 'success' : 'info', data.products.length ? t(':count products added.', { count: n || data.products.length }) : t('No products found'));
    } finally {
        loading.value = '';
    }
}
async function makeBarcodes() {
    loading.value = 'barcodes';
    try {
        const { data } = await axios.post(route('admin.labels.barcodes'), { ids: noBarcode.value.map((r) => r.product.id) });
        for (const r of queue.value) if (data.barcodes[r.product.id]) r.product.barcode = data.barcodes[r.product.id];
        toast('success', t('Barcodes made for :count products.', { count: Object.keys(data.barcodes).length }));
    } finally {
        loading.value = '';
    }
}

// --- per-row options ---------------------------------------------------------
const fields = computed(() => template.value?.design.fields ?? {});
const minor = (major) => {
    try {
        return major === '' || major === null ? null : fromMajor(String(major), decimals());
    } catch {
        return null;
    }
};
const printable = (r) => ({ ...r, quantity: Number(r.quantity) || 0, old_price: minor(r.old_price), grams: Number(r.grams) || 0 });
const preview = computed(() => {
    const r = queue.value.find((x) => x.key === selectedKey.value) ?? queue.value[0];
    return r ? printable(r) : sample();
});
const previewItem = (tpl) => itemFor(preview.value, tpl);
const step = (r, n) => (r.quantity = Math.max(0, Math.min(999, (Number(r.quantity) || 0) + n)));

// --- the bridge (label printer on the cashier computer) ----------------------
const bridge = props.bridge?.url ? createBridge(props.bridge.url, { token: props.bridge.token }) : null;
const bridgeInfo = ref(null);
onMounted(async () => {
    if (!bridge) return;
    try {
        bridgeInfo.value = await bridge.status();
    } catch {
        bridgeInfo.value = null;
    }
});
const bridgePrinters = computed(() => {
    const info = bridgeInfo.value;
    if (!info) return [];
    const labels = info.label_printers ?? [];
    return [...labels, ...(info.printers ?? []).filter((p) => !labels.includes(p)), 'receipt'];
});
const output = ref('dialog');
const printer = ref('');
watch([template, bridgeInfo], ([tpl, info]) => {
    const usable = tpl?.media === 'roll' && info;
    output.value = usable && (tpl.printer || info.label_printers?.length) ? 'bridge' : 'dialog';
    printer.value = tpl?.printer || info?.label_printers?.[0] || bridgePrinters.value[0] || '';
}, { immediate: true });
async function readScale(r) {
    try {
        const { grams, stable } = await bridge.readScale();
        r.grams = grams;
        if (!stable) toast('info', t('The scale is not steady yet.'));
    } catch (e) {
        toast('error', e.message);
    }
}

// --- printing -------------------------------------------------------------------
const skip = ref(0);
const pages = computed(() => (template.value?.media === 'sheet' ? Math.ceil((skip.value + totalLabels.value) / (template.value.columns * template.value.rows)) : 0));
const printing = ref(false);
const progress = ref(0);
async function print() {
    const tpl = template.value;
    const rows = queue.value.map(printable).filter((r) => r.quantity > 0);
    if (!tpl || !rows.length) return;
    const missingWeight = rows.find((r) => r.product.weighable && fields.value.price && !r.grams && tpl.design.layout === 'weighed');
    if (missingWeight) return toast('error', t('Enter the weight of :name.', { name: missingWeight.product.name }));
    printing.value = true;
    progress.value = 0;
    try {
        const viaBridge = output.value === 'bridge' && bridgeInfo.value;
        const drawn = await drawJobs(tpl, rows.map((r) => ({ item: itemFor(r, tpl), copies: r.quantity })), { dpmm: viaBridge ? 8 : 12 });
        if (viaBridge) await printBridge(tpl, drawn, bridge, printer.value === 'receipt' ? null : printer.value, (n) => (progress.value = n));
        else if (tpl.media === 'sheet') await printSheets(tpl, drawn, { skip: skip.value });
        else await printRoll(tpl, drawn);
        axios.post(route('admin.labels.printed'), { template_id: tpl.id, labels: totalLabels.value, products: rows.length }).catch(() => {});
        if (tpl.media === 'sheet') skip.value = (skip.value + totalLabels.value) % (tpl.columns * tpl.rows);
        toast('success', t(':count labels sent to the printer.', { count: totalLabels.value }));
    } catch (e) {
        toast('error', `${t('Printing failed')}: ${e.message}`);
    } finally {
        printing.value = false;
    }
}
const previewScale = computed(() => (template.value ? Math.min(7, 300 / template.value.width_mm, 230 / template.value.height_mm) : 6));
const editorItem = (tpl) => itemFor(preview.value, tpl);
const fmtMajor = (v) => toMajor(v, decimals());
</script>

<template>
    <Head :title="t('Print labels')" />
    <AdminLayout :title="t('Print labels')">
        <UiPageHeader :title="t('Print labels')" :description="t('Price and barcode labels for your products, on a label printer or A4 sticker sheets.')">
            <UiButton v-if="canDesign" variant="secondary" icon="plus" @click="edit(null)">{{ t('New template') }}</UiButton>
        </UiPageHeader>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
            <!-- what to print -->
            <UiCard :padded="false" class="min-w-0">
                <div class="space-y-3 border-b border-line p-4">
                    <div class="relative">
                        <UiIcon name="scan-barcode" class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
                        <input
                            v-model="search"
                            type="search"
                            autofocus
                            class="w-full rounded-control border-line bg-surface py-3 pe-3 ps-11 text-base focus:border-primary focus:ring-primary"
                            :placeholder="t('Scan a barcode or search for a product')"
                            @keydown.enter.prevent="enter"
                            @keydown.esc="results = []"
                        />
                        <ul v-if="results.length" class="absolute inset-x-0 top-full z-20 mt-1 max-h-80 overflow-y-auto rounded-control border border-line bg-surface shadow-pop">
                            <li v-for="p in results" :key="p.id">
                                <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-start hover:bg-ink/5" @click="pick(p)">
                                    <span class="min-w-0">
                                        <span class="block truncate font-medium">{{ p.name }}<span v-if="p.variant" class="text-muted"> · {{ p.variant }}</span></span>
                                        <span class="num block text-xs text-muted" dir="ltr">{{ p.barcode ?? p.sku ?? '' }}</span>
                                    </span>
                                    <span class="num shrink-0 text-sm">{{ itemFor({ product: p }, template).price }}</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="flex items-end gap-2">
                            <div class="w-44"><UiSelect v-model="category" :options="categories.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('A whole category')" /></div>
                            <UiButton variant="secondary" icon="folder-tree" :disabled="!category" :loading="loading === 'category'" @click="addFrom('category')">{{ t('Add') }}</UiButton>
                        </div>
                        <div class="flex items-end gap-2">
                            <label class="block">
                                <span class="mb-1 block text-xs text-muted">{{ t('Price changed since') }}</span>
                                <input v-model="since" type="date" class="rounded-control border-line bg-surface py-2 text-sm focus:border-primary focus:ring-primary" />
                            </label>
                            <UiButton variant="secondary" icon="refresh-cw" :loading="loading === 'since'" @click="addFrom('since')">{{ t('Add') }}</UiButton>
                        </div>
                        <span class="flex-1" />
                        <UiButton v-if="queue.length" variant="ghost" icon="trash-2" @click="clear">{{ t('Clear') }}</UiButton>
                    </div>
                </div>

                <div v-if="noBarcode.length" class="flex flex-wrap items-center gap-3 border-b border-line bg-warning/10 px-4 py-2.5 text-sm">
                    <UiIcon name="triangle-alert" class="size-4 text-warning" />
                    <span class="flex-1">{{ t(':count products have no barcode.', { count: noBarcode.length }) }}</span>
                    <UiButton v-if="can('products.edit')" size="sm" variant="secondary" icon="scan-barcode" :loading="loading === 'barcodes'" @click="makeBarcodes">{{ t('Make barcodes') }}</UiButton>
                </div>

                <ul v-if="queue.length" class="divide-y divide-line">
                    <li
                        v-for="r in queue"
                        :key="r.key"
                        class="grid cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-3 transition-colors sm:grid-cols-[minmax(0,1fr)_auto_auto]"
                        :class="(selectedKey ?? queue[0]?.key) === r.key ? 'bg-primary/5' : 'hover:bg-ink/[.03]'"
                        @click="selectedKey = r.key"
                    >
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ r.product.name }}<span v-if="r.product.variant" class="text-muted"> · {{ r.product.variant }}</span></div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted">
                                <span class="num font-medium text-ink">{{ itemFor({ product: r.product }, template).price }}</span>
                                <span v-if="r.product.barcode" class="num inline-flex items-center gap-1" dir="ltr"><UiIcon name="scan-barcode" class="size-3.5" />{{ r.product.barcode }}</span>
                                <UiBadge v-else-if="!(r.product.weighable && r.product.scale_code)" tone="warning">{{ t('No barcode') }}</UiBadge>
                                <span v-if="r.product.weighable" class="inline-flex items-center gap-1"><UiIcon name="scale" class="size-3.5" />{{ t('Weighed') }}</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-1 justify-self-end sm:order-last" @click.stop>
                            <button type="button" class="grid size-9 place-items-center rounded-control border border-line hover:bg-ink/5" :aria-label="t('Fewer')" @click="step(r, -1)"><UiIcon name="minus" class="size-4" /></button>
                            <input v-model.number="r.quantity" type="number" min="0" max="999" class="num w-16 rounded-control border-line bg-surface py-1.5 text-center focus:border-primary focus:ring-primary" />
                            <button type="button" class="grid size-9 place-items-center rounded-control border border-line hover:bg-ink/5" :aria-label="t('More')" @click="step(r, 1)"><UiIcon name="plus" class="size-4" /></button>
                            <button type="button" class="ms-1 grid size-9 place-items-center rounded-control text-muted hover:bg-danger/10 hover:text-danger" :aria-label="t('Remove')" @click="remove(r)"><UiIcon name="x" class="size-4" /></button>
                        </div>
                        <div v-if="fields.old_price || fields.date || r.product.weighable" class="col-span-full flex flex-wrap items-center gap-2 sm:col-span-1" @click.stop>
                            <label v-if="r.product.weighable" class="flex items-center gap-1 text-xs text-muted">
                                <input v-model.number="r.grams" type="number" min="0" step="5" :placeholder="t('Grams')" class="num w-24 rounded-control border-line bg-surface py-1 text-sm focus:border-primary focus:ring-primary" />
                                {{ t('g') }}
                                <button v-if="bridgeInfo?.scale" type="button" class="rounded-control p-1 text-primary hover:bg-primary/10" :title="t('Read the scale')" @click="readScale(r)"><UiIcon name="scale" class="size-4" /></button>
                            </label>
                            <input v-if="fields.old_price" v-model="r.old_price" type="text" inputmode="decimal" :placeholder="t('Was (offer)')" class="num w-28 rounded-control border-line bg-surface py-1 text-sm focus:border-primary focus:ring-primary" />
                            <input v-if="fields.date || r.product.weighable" v-model="r.date" type="date" :title="t(template?.design.date_label ?? 'Date')" class="rounded-control border-line bg-surface py-1 text-sm focus:border-primary focus:ring-primary" />
                        </div>
                    </li>
                </ul>
                <UiEmptyState v-else icon="tags" :title="t('No labels yet')" :description="t('Scan products, add a whole category, or the products whose price changed. You can also print from a purchase order.')" />

                <div v-if="queue.length" class="flex items-center justify-between border-t border-line px-4 py-3 text-sm text-muted">
                    <span>{{ t(':count products', { count: queue.length }) }}</span>
                    <span class="num font-medium text-ink">{{ t(':count labels', { count: totalLabels }) }}</span>
                </div>
            </UiCard>

            <!-- how to print -->
            <div class="space-y-4 lg:sticky lg:top-4 lg:self-start">
                <UiCard :padded="false">
                    <div class="flex items-center justify-between border-b border-line px-4 py-3">
                        <h2 class="font-semibold">{{ t('Template') }}</h2>
                        <UiButton v-if="canDesign && template" size="sm" variant="ghost" icon="pencil" @click="edit(template)">{{ t('Edit') }}</UiButton>
                    </div>
                    <div class="max-h-64 space-y-1 overflow-y-auto p-2">
                        <button
                            v-for="tpl in templates"
                            :key="tpl.id"
                            type="button"
                            class="flex w-full items-center gap-3 rounded-control px-3 py-2 text-start transition"
                            :class="template?.id === tpl.id ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'"
                            @click="templateId = tpl.id"
                        >
                            <UiIcon :name="tpl.media === 'sheet' ? 'file-text' : 'printer'" class="size-4 shrink-0" />
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ tpl.name }}</span>
                            <span class="num shrink-0 text-xs text-muted" dir="ltr">{{ size(tpl) }}</span>
                        </button>
                    </div>
                    <div v-if="template" class="flex items-center justify-center border-t border-line bg-[repeating-conic-gradient(rgb(var(--color-ink)/.04)_0_25%,transparent_0_50%)] bg-[length:16px_16px] px-4 py-8">
                        <LabelCanvas :template="template" :item="previewItem(template)" :scale="previewScale" />
                    </div>
                </UiCard>

                <UiCard v-if="template">
                    <div class="space-y-4">
                        <SheetPicker v-if="template.media === 'sheet'" v-model="skip" :template="template" :count="totalLabels" />

                        <div v-else>
                            <div class="mb-1.5 text-sm font-medium">{{ t('Print through') }}</div>
                            <div class="grid grid-cols-2 gap-1 rounded-control bg-ink/5 p-1 text-sm">
                                <button type="button" class="rounded-control px-3 py-2 transition" :class="output === 'bridge' ? 'bg-surface font-medium shadow-card' : 'text-muted'" :disabled="!bridgeInfo" @click="output = 'bridge'">{{ t('Label printer') }}</button>
                                <button type="button" class="rounded-control px-3 py-2 transition" :class="output === 'dialog' ? 'bg-surface font-medium shadow-card' : 'text-muted'" @click="output = 'dialog'">{{ t('Print dialog') }}</button>
                            </div>
                            <UiSelect v-if="output === 'bridge'" v-model="printer" class="mt-3" :options="bridgePrinters.map((p) => ({ value: p, label: p === 'receipt' ? t('Receipt printer') : p }))" />
                            <p class="mt-2 text-xs text-muted">
                                <template v-if="!bridgeInfo">{{ t('The hardware bridge is not running on this computer: the print dialog is used. Choose the label printer there, with paper size') }} <b class="num" dir="ltr">{{ size(template) }} mm</b>.</template>
                                <template v-else-if="output === 'dialog'">{{ t('Choose the label printer in the dialog, with paper size') }} <b class="num" dir="ltr">{{ size(template) }} mm</b>.</template>
                                <template v-else>{{ t('Straight to the printer, no dialog.') }}</template>
                            </p>
                        </div>

                        <UiButton size="lg" icon="printer" class="w-full" :disabled="!totalLabels" :loading="printing" @click="print">
                            <template v-if="printing && progress">{{ progress }} / {{ totalLabels }}</template>
                            <template v-else>{{ totalLabels ? t('Print :count labels', { count: totalLabels }) : t('Print') }}</template>
                        </UiButton>
                        <p v-if="pages" class="num text-center text-xs text-muted">{{ t(':count sheets', { count: pages }) }}</p>
                    </div>
                </UiCard>
            </div>
        </div>

        <TemplateEditor v-model="editorOpen" :template="editing" :item="editorItem" :printers="bridgeInfo?.label_printers ?? []" @saved="saved" @deleted="deleted" />
    </AdminLayout>
</template>
