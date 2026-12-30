<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiIcon, UiInput, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import ScanInput from '../Components/ScanInput.vue';

/** The warehouse app on a phone: look up, count and receive by scanning. */
const props = defineProps({ locations: Array, counts: Array, suppliers: Array, canAdjust: Boolean, modes: Array });
const { t } = useTrans();
const { money } = useMoney();
const purchasesMode = computed(() => props.modes.find((m) => m.key === 'purchases'));
const tabs = computed(() => [
    { key: 'lookup', label: t('Look up'), icon: 'search' },
    ...(props.canAdjust ? [{ key: 'count', label: t('Count'), icon: 'clipboard-list' }, { key: 'receive', label: t('Receive'), icon: 'package-check' }] : []),
    ...(purchasesMode.value ? [{ key: 'purchases', label: t('Purchase orders'), icon: 'shopping-bag' }] : []),
    // Modes that are pages of their own (the store map): a link in the tab bar.
    ...props.modes.filter((m) => m.link).map((m) => ({ key: m.key, label: m.label, icon: m.icon ?? 'circle', href: m.link })),
]);
// Links about the product just looked up (where it sits on the shelves…).
const productLinks = computed(() => props.modes.filter((m) => m.link && m.product_param));
const tab = ref('lookup');
const scanner = ref(null);
const message = ref(null); // { tone, text }
const busy = ref(false);
const say = (tone, text) => {
    message.value = { tone, text };
    navigator.vibrate?.(tone === 'danger' ? [80, 60, 80] : 40);
};
const errorText = (e) => e.response?.data?.message ?? t('Could not reach the server.');

async function lookup(code) {
    try {
        return (await axios.get(route('stock-app.lookup'), { params: { code } })).data;
    } catch (e) {
        say('danger', e.response?.status === 404 ? `${t('Unknown barcode')}: ${code}` : errorText(e));
        return null;
    }
}

// --- look up
const found = ref(null);
async function onLookup(code) {
    const hit = await lookup(code);
    if (hit) {
        found.value = hit;
        message.value = null;
    }
}

// --- count
const counts = ref([...props.counts]);
const count = ref(null);
const countLines = ref([]);
const countLocation = ref(props.locations[0]?.id ?? null);
const step = ref('1'); // what one scan adds
async function openCount(c) {
    count.value = c;
    countLines.value = (await axios.get(route('stock-app.counts.show', c.id))).data.lines;
    await nextTick();
    scanner.value?.focus();
}
async function startCount() {
    busy.value = true;
    try {
        const { data } = await axios.post(route('stock-app.counts.store'), { location_id: countLocation.value });
        counts.value.unshift(data.count);
        await openCount(data.count);
    } finally {
        busy.value = false;
    }
}
async function scanCount(code, mode = 'add', quantity = null) {
    const hit = typeof code === 'object' ? code : await lookup(code);
    if (!hit) return;
    try {
        const { data } = await axios.post(route('stock-app.counts.scan', count.value.id), { product_id: hit.product.id, quantity: quantity ?? (hit.quantity !== '1' ? hit.quantity : step.value), mode });
        const i = countLines.value.findIndex((l) => l.product_id === data.line.product_id);
        const line = { ...data.line, name: hit.product?.name ?? countLines.value[i]?.name };
        if (i >= 0) countLines.value.splice(i, 1);
        countLines.value.unshift(line);
        say('success', `${line.name}: ${line.counted}`);
    } catch (e) {
        say('danger', errorText(e));
    }
}
function setCounted(line) {
    const v = prompt(t('Counted quantity'), line.counted ?? '0');
    if (v !== null && /^\d+(\.\d{1,3})?$/.test(v.trim())) scanCount({ product: { id: line.product_id, name: line.name }, quantity: '1' }, 'set', v.trim());
}
async function finishCount() {
    if (!confirm(t('Apply the count? Stock is set to what you counted.'))) return;
    busy.value = true;
    try {
        const { data } = await axios.post(route('stock-app.counts.validate', count.value.id));
        say('success', `${t('Count applied')}: ${data.changed}`);
        counts.value = counts.value.filter((c) => c.id !== count.value.id);
        count.value = null;
    } catch (e) {
        say('danger', errorText(e));
    } finally {
        busy.value = false;
    }
}

// --- free receiving
const received = ref([]); // { product, quantity }
const receiveLocation = ref(props.locations[0]?.id ?? null);
const supplier = ref(null);
const reference = ref('');
async function scanReceive(code) {
    const hit = await lookup(code);
    if (!hit) return;
    const row = received.value.find((r) => r.product.id === hit.product.id);
    if (row) row.quantity = String(Math.round((parseFloat(row.quantity) + parseFloat(hit.quantity)) * 1000) / 1000);
    else received.value.unshift({ product: hit.product, quantity: hit.quantity });
    say('success', hit.product.name);
}
async function confirmReceive() {
    busy.value = true;
    try {
        const { data } = await axios.post(route('stock-app.receive'), {
            location_id: receiveLocation.value, supplier_id: supplier.value, reference: reference.value,
            lines: received.value.map((r) => ({ product_id: r.product.id, quantity: r.quantity })),
        });
        say('success', `${t('Received')} ${data.receipt} · ${money(data.value)}`);
        received.value = [];
        reference.value = '';
    } catch (e) {
        say('danger', errorText(e));
    } finally {
        busy.value = false;
    }
}

// --- purchase orders (Purchasing module)
const orders = ref(null);
const order = ref(null);
const arrived = ref({}); // line id => qty
const supplierRef = ref('');
async function loadOrders() {
    orders.value = (await axios.get(purchasesMode.value.orders)).data.orders;
}
function openOrder(o) {
    order.value = o;
    arrived.value = Object.fromEntries(o.lines.map((l) => [l.id, 0]));
}
async function scanOrder(code) {
    const hit = await lookup(code);
    if (!hit) return;
    const line = order.value.lines.find((l) => l.product_id === hit.product.id);
    if (!line) return say('danger', `${hit.product.name}: ${t('not on this order')}`);
    arrived.value[line.id] = Math.round((arrived.value[line.id] + parseFloat(hit.quantity)) * 1000) / 1000;
    say(arrived.value[line.id] > parseFloat(line.ordered) ? 'warning' : 'success', `${line.name}: ${arrived.value[line.id]} / ${line.ordered}`);
}
async function receiveOrder() {
    busy.value = true;
    try {
        const { data } = await axios.post(purchasesMode.value.receive.replace('__ID__', order.value.id), {
            received: Object.fromEntries(Object.entries(arrived.value).map(([k, v]) => [k, String(v)])), supplier_reference: supplierRef.value || null,
        });
        say('success', `${t('Received')} · ${data.bill} · ${money(data.total)}`);
        order.value = null;
        await loadOrders();
    } catch (e) {
        say('danger', errorText(e));
    } finally {
        busy.value = false;
    }
}

function onCode(code) {
    if (tab.value === 'lookup') return onLookup(code);
    if (tab.value === 'count' && count.value) return scanCount(code);
    if (tab.value === 'receive') return scanReceive(code);
    if (tab.value === 'purchases' && order.value) return scanOrder(code);
}
async function switchTab(key) {
    tab.value = key;
    message.value = null;
    if (key === 'purchases' && !orders.value) await loadOrders();
}
const showScanner = computed(() => tab.value === 'lookup' || tab.value === 'receive' || (tab.value === 'count' && count.value) || (tab.value === 'purchases' && order.value));
const toneClass = { success: 'bg-success/15 text-success', danger: 'bg-danger/15 text-danger', warning: 'bg-warning/15 text-warning' };
</script>

<template>
    <Head :title="t('Warehouse app')" />
    <div class="flex min-h-screen flex-col bg-surface-2">
        <header class="on-wall sticky top-0 z-20 flex items-center gap-3 rounded-b-[1.5rem] bg-wall px-4 py-4">
            <Link :href="route('admin.stock.index')" class="rounded-control p-1 text-muted hover:bg-ink/5"><UiIcon name="warehouse" /></Link>
            <h1 class="flex-1 text-lg font-semibold">{{ t('Warehouse app') }}</h1>
        </header>

        <main class="flex-1 space-y-4 p-4 pb-24">
            <ScanInput v-if="showScanner" ref="scanner" @code="onCode" />
            <p v-if="message" class="rounded-control px-3 py-2 text-sm font-medium" :class="toneClass[message.tone]" data-test="scan-message">{{ message.text }}</p>

            <!-- look up -->
            <template v-if="tab === 'lookup'">
                <div v-if="found" class="space-y-3 rounded-card bg-surface p-4 shadow-card" data-test="lookup-result">
                    <p class="text-lg font-semibold">{{ found.product.name }}</p>
                    <p class="num text-sm text-muted">{{ found.product.sku }} · {{ t('Price') }} {{ money(found.product.price) }} · {{ t('Cost') }} {{ money(found.product.cost) }}</p>
                    <div v-for="q in found.on_hand" :key="q.location_id" class="flex justify-between border-t border-line/60 pt-2"><span>{{ q.location }}</span><span class="num font-semibold">{{ q.quantity }}</span></div>
                    <p v-if="!found.on_hand.length" class="text-sm text-muted">{{ t('None in stock') }}</p>
                    <a v-for="m in productLinks" :key="m.key" :href="`${m.link}?${m.product_param}=${found.product.id}`" class="flex items-center justify-center gap-2 rounded-control border border-line py-2 text-sm font-medium text-primary hover:bg-primary/5">
                        <UiIcon :name="m.icon ?? 'map-pin'" :size="16" />{{ m.product_label ?? m.label }}
                    </a>
                </div>
                <p v-else class="py-10 text-center text-muted">{{ t('Scan a product to see its stock on every shelf.') }}</p>
            </template>

            <!-- count -->
            <template v-if="tab === 'count'">
                <div v-if="!count" class="space-y-3">
                    <button v-for="c in counts" :key="c.id" type="button" class="flex w-full items-center gap-3 rounded-card bg-surface p-4 text-start shadow-card" @click="openCount(c)">
                        <UiIcon name="clipboard-list" class="text-primary" /><span class="flex-1"><span class="num font-semibold">{{ c.number }}</span> · {{ c.location }}</span><UiIcon name="arrow-left" class="ltr:rotate-180 text-muted" />
                    </button>
                    <div class="space-y-3 rounded-card bg-surface p-4 shadow-card">
                        <UiSelect v-model="countLocation" :label="t('Shelf to count')" :options="locations.map((l) => ({ value: l.id, label: l.name }))" />
                        <UiButton class="w-full" size="touch" icon="plus" :loading="busy" @click="startCount">{{ t('Start a new count') }}</UiButton>
                    </div>
                </div>
                <template v-else>
                    <div class="flex items-center gap-2">
                        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" @click="count = null"><UiIcon name="arrow-left" class="ltr:rotate-180" /></button>
                        <p class="flex-1 font-semibold"><span class="num">{{ count.number }}</span> · {{ count.location }}</p>
                        <UiInput v-model="step" class="w-20" inputmode="decimal" :title="t('Each scan adds')" />
                    </div>
                    <div class="divide-y divide-line rounded-card bg-surface shadow-card">
                        <button v-for="l in countLines" :key="l.product_id" type="button" class="flex w-full items-center gap-3 px-4 py-3 text-start" @click="setCounted(l)">
                            <span class="flex-1">{{ l.name }}</span>
                            <span class="num text-xs text-muted">{{ t('Expected') }} {{ l.expected }}</span>
                            <span class="num w-14 text-end text-lg font-bold" :class="l.counted === null ? 'text-muted' : parseFloat(l.counted) === parseFloat(l.expected) ? 'text-success' : 'text-warning'">{{ l.counted ?? '—' }}</span>
                        </button>
                        <p v-if="!countLines.length" class="p-6 text-center text-muted">{{ t('Scan each item on the shelf.') }}</p>
                    </div>
                    <UiButton class="w-full" size="touch" icon="check" :disabled="!countLines.length" :loading="busy" @click="finishCount">{{ t('Apply the count') }}</UiButton>
                </template>
            </template>

            <!-- receive -->
            <template v-if="tab === 'receive'">
                <div class="divide-y divide-line rounded-card bg-surface shadow-card">
                    <div v-for="(r, i) in received" :key="r.product.id" class="flex items-center gap-3 px-4 py-2">
                        <span class="flex-1">{{ r.product.name }}</span>
                        <UiInput v-model="r.quantity" class="w-24" inputmode="decimal" />
                        <button type="button" class="p-1 text-muted hover:text-danger" @click="received.splice(i, 1)"><UiIcon name="x" :size="16" /></button>
                    </div>
                    <p v-if="!received.length" class="p-6 text-center text-muted">{{ t('Scan what arrived; each scan adds one.') }}</p>
                </div>
                <div v-if="received.length" class="space-y-3 rounded-card bg-surface p-4 shadow-card">
                    <UiSelect v-model="receiveLocation" :label="t('Into')" :options="locations.map((l) => ({ value: l.id, label: l.name }))" />
                    <UiSelect v-model="supplier" :label="t('Supplier')" :options="[{ value: null, label: '—' }, ...suppliers.map((s) => ({ value: s.id, label: s.name }))]" />
                    <UiInput v-model="reference" :label="t('Supplier invoice no.')" />
                    <UiButton class="w-full" size="touch" icon="package-check" :loading="busy" @click="confirmReceive">{{ t('Receive into stock') }}</UiButton>
                </div>
            </template>

            <!-- purchase orders -->
            <template v-if="tab === 'purchases'">
                <div v-if="!order" class="space-y-3">
                    <button v-for="o in orders ?? []" :key="o.id" type="button" class="flex w-full items-center gap-3 rounded-card bg-surface p-4 text-start shadow-card" @click="openOrder(o)">
                        <UiIcon name="shopping-bag" class="text-primary" /><span class="flex-1"><span class="num font-semibold">{{ o.number }}</span> · {{ o.supplier }}</span><span class="text-sm text-muted">{{ o.lines.length }}</span>
                    </button>
                    <p v-if="orders && !orders.length" class="py-10 text-center text-muted">{{ t('No open purchase orders.') }}</p>
                </div>
                <template v-else>
                    <div class="flex items-center gap-2">
                        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" @click="order = null"><UiIcon name="arrow-left" class="ltr:rotate-180" /></button>
                        <p class="flex-1 font-semibold"><span class="num">{{ order.number }}</span> · {{ order.supplier }}</p>
                    </div>
                    <div class="divide-y divide-line rounded-card bg-surface shadow-card">
                        <div v-for="l in order.lines" :key="l.id" class="flex items-center gap-3 px-4 py-3">
                            <span class="flex-1">{{ l.name }}</span>
                            <input v-model.number="arrived[l.id]" inputmode="decimal" class="ui-field num h-9 w-20 text-center" />
                            <span class="num w-16 text-sm" :class="arrived[l.id] >= parseFloat(l.ordered) ? 'text-success' : 'text-muted'">/ {{ l.ordered }}</span>
                        </div>
                    </div>
                    <UiInput v-model="supplierRef" :label="t('Supplier invoice no.')" />
                    <UiButton class="w-full" size="touch" icon="package-check" :loading="busy" @click="receiveOrder">{{ t('Receive the order') }}</UiButton>
                </template>
            </template>
        </main>

        <nav class="fixed inset-x-0 bottom-0 z-20 grid border-t border-line bg-surface" :style="{ gridTemplateColumns: `repeat(${tabs.length}, minmax(0, 1fr))` }">
<template v-for="x in tabs" :key="x.key">
                <a v-if="x.href" :href="x.href" class="flex flex-col items-center gap-1 py-2 text-xs text-muted"><UiIcon :name="x.icon" :size="20" />{{ x.label }}</a>
                <button v-else type="button" class="flex flex-col items-center gap-1 py-2 text-xs" :class="tab === x.key ? 'text-primary' : 'text-muted'" @click="switchTab(x.key)">
                    <UiIcon :name="x.icon" :size="20" />{{ x.label }}
                </button>
            </template>
        </nav>
    </div>
</template>
