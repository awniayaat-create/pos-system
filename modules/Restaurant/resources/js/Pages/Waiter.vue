<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiEmptyState, UiIcon, UiInput, UiModal, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { priceOrder } from '@modules/Pricing/resources/js/pricing';
import FloorView from '../Components/FloorView.vue';
import OptionPicker from '../Components/OptionPicker.vue';
import { groupsFor, ticketLines, unsentCount } from '../options';

/**
 * The waiter app, sized for a phone: pick a table, add dishes (with their options),
 * send to the kitchen. The bill lives on the server, so the cashier sees it at once.
 */
const props = defineProps({ registers: Array, configId: Number, catalog: Object, floors: Array, options: Object, waiter: Object });
const { t } = useTrans();
const { money } = useMoney();
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));
const newUuid = () => (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);

const view = ref('floor'); // floor | ticket | menu
const floorId = ref(props.floors[0]?.id ?? null);
const floor = computed(() => props.floors.find((f) => f.id === floorId.value));
const open = ref([]); // open bills of the register
const now = ref(Date.now());
const online = ref(true);
const busy = ref(false);
const ticket = ref(null);
const chooser = ref(null); // a table with several bills
const picker = ref(null); // { product, groups, resolve }
const noteLine = ref(null);
let poll = null;

const byTable = computed(() => {
    const map = {};
    for (const x of open.value) if (x.table_id) (map[x.table_id] ??= []).push(x);
    return map;
});
const products = computed(() => new Map(props.catalog.products.map((p) => [p.id, p])));
const total = computed(() => (ticket.value ? priceOrder(ticket.value.lines.map((l) => ({ ...l, taxes: products.value.get(l.product_id)?.taxes ?? [] }))).total : 0));
const unsent = computed(() => (ticket.value ? unsentCount(ticket.value.lines) : 0));
const dirty = computed(() => ticket.value && ticket.value.saved !== JSON.stringify(ticketLines(ticket.value.lines)) + ticket.value.guests);

async function refresh() {
    if (!props.configId) return;
    try {
        const { data } = await axios.get(route('pos.restaurant.floor', props.configId));
        open.value = data.tickets;
        now.value = Date.now();
        online.value = true;
    } catch {
        online.value = false;
    }
}
onMounted(() => {
    refresh();
    poll = setInterval(() => view.value === 'floor' && refresh(), 5000);
});
onBeforeUnmount(() => clearInterval(poll));

function remember(t) {
    t.saved = JSON.stringify(ticketLines(t.lines)) + t.guests;
    return t;
}
async function tapTable(table) {
    const bills = byTable.value[table.id] ?? [];
    if (bills.length > 1) return (chooser.value = { table, bills });
    if (bills.length === 1) return openTicket(bills[0].uuid);
    ticket.value = remember({ uuid: newUuid(), table_id: table.id, name: table.name, guests: 0, lines: [], version: null });
    view.value = 'menu';
}
function newBillAt(table) {
    chooser.value = null;
    ticket.value = remember({ uuid: newUuid(), table_id: table.id, name: table.name, guests: 0, lines: [], version: null });
    view.value = 'menu';
}
async function openTicket(uuid) {
    chooser.value = null;
    try {
        busy.value = true;
        const { data } = await axios.get(route('pos.restaurant.tickets.show', uuid));
        ticket.value = remember({ ...data.ticket, lines: data.ticket.lines.map((l) => ({ ...l, quantity: String(parseFloat(l.quantity)), sent: String(parseFloat(l.sent ?? 0)) })) });
        view.value = 'ticket';
    } catch (e) {
        toast('error', e.response?.data?.message ?? t('No connection'));
    } finally {
        busy.value = false;
    }
}

// Menu
const category = ref(null);
const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.catalog.products.filter((p) => (q ? p.name.toLowerCase().includes(q) || (p.name_alt ?? '').toLowerCase().includes(q) : !category.value || p.category_id === category.value));
});
function askOptions(product, groups) {
    return new Promise((resolve) => (picker.value = { product, groups, resolve }));
}
function pickerDone(options) {
    picker.value?.resolve(options);
    picker.value = null;
}
async function add(product) {
    if (product.available === false) return toast('warning', t('This item is sold out.'));
    const groups = groupsFor(props.options, product.id);
    const options = groups.length ? await askOptions(product, groups) : [];
    if (options === null) return;
    const key = (list) => list.map((o) => o.id).sort((a, b) => a - b).join(',');
    const same = ticket.value.lines.find((l) => l.product_id === product.id && !l.note && key(l.options ?? []) === key(options));
    if (same) same.quantity = String(parseFloat(same.quantity) + 1);
    else ticket.value.lines.push({
        key: newUuid(), product_id: product.id, name: product.name, quantity: '1', sent: '0',
        unit_price: product.price + options.reduce((s, o) => s + o.price, 0),
        options: options.map((o) => ({ id: o.id, name: o.name, price: o.price })), note: '', discount_percent: '0', course: 1,
    });
}
const inBill = computed(() => {
    const n = {};
    for (const l of ticket.value?.lines ?? []) n[l.product_id] = (n[l.product_id] ?? 0) + parseFloat(l.quantity);
    return n;
});
function step(line, delta) {
    const next = parseFloat(line.quantity) + delta;
    if (next < parseFloat(line.sent ?? 0)) return toast('warning', t('Ask a manager at the register to cancel sent items.'));
    if (next <= 0) ticket.value.lines = ticket.value.lines.filter((l) => l !== line);
    else line.quantity = String(next);
}
const lineCount = computed(() => ticket.value?.lines.reduce((s, l) => s + parseFloat(l.quantity), 0) ?? 0);

async function save(send) {
    try {
        busy.value = true;
        const { data } = await axios.put(route('pos.restaurant.tickets.save', ticket.value.uuid), {
            config_id: props.configId, table_id: ticket.value.table_id, guests: ticket.value.guests, total: total.value,
            version: ticket.value.version, send, lines: ticketLines(ticket.value.lines),
        });
        const sent = Object.fromEntries(data.ticket.lines.map((l) => [l.key, String(parseFloat(l.sent ?? 0))]));
        for (const l of ticket.value.lines) l.sent = sent[l.key] ?? l.sent;
        ticket.value.version = data.ticket.version;
        ticket.value.name = data.ticket.name;
        remember(ticket.value);
        toast('success', send ? t('Sent to the kitchen') : t('Saved.'));
        if (send) back();
    } catch (e) {
        const body = e.response?.data;
        if (e.response?.status === 409 && body?.ticket) {
            toast('warning', body.message);
            if (body.ticket.state === 'open') openTicket(body.ticket.uuid);
            else back();
        } else {
            toast('error', body?.message ?? t('No connection'));
        }
    } finally {
        busy.value = false;
    }
}
function back() {
    if (view.value === 'menu' && ticket.value?.version) return (view.value = 'ticket');
    if (view.value === 'menu' && ticket.value?.lines.length) return (view.value = 'ticket');
    if (dirty.value && ticket.value.lines.length && !confirm(t('Leave without sending? The changes will be lost.'))) return;
    ticket.value = null;
    view.value = 'floor';
    refresh();
}
function switchRegister(e) {
    router.get(route('waiter.index'), { config: e.target.value });
}
watch(() => props.floors, () => (floorId.value = props.floors[0]?.id ?? null));
</script>

<template>
    <Head :title="t('Waiter')" />
    <div class="mx-auto flex min-h-screen max-w-3xl flex-col bg-bg text-ink">
        <!-- Header -->
        <header class="on-wall sticky top-0 z-20 flex items-center gap-2 rounded-b-[1.5rem] bg-wall px-3 py-3">
            <button v-if="view !== 'floor'" type="button" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')" @click="back"><UiIcon name="arrow-left" class="rtl:rotate-180" /></button>
            <Link v-else :href="route('dashboard')" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')"><UiIcon name="arrow-left" class="rtl:rotate-180" /></Link>
            <div class="min-w-0 flex-1">
                <div class="truncate font-semibold">{{ ticket ? ticket.name : t('Tables') }}</div>
                <div class="truncate text-xs text-muted">{{ waiter.name }}</div>
            </div>
            <span v-if="!online" class="flex items-center gap-1 text-sm text-danger"><UiIcon name="wifi-off" class="h-4 w-4" /></span>
            <select v-if="view === 'floor' && registers.length > 1" class="ui-field on-surface w-auto py-1 text-sm" :value="configId" @change="switchRegister">
                <option v-for="r in registers" :key="r.id" :value="r.id">{{ r.name }}</option>
            </select>
            <button v-if="view === 'menu'" type="button" class="relative rounded-control bg-primary px-3 py-2 text-sm font-medium text-primary-fg" @click="view = 'ticket'">
                {{ t('Bill') }} <span class="num">({{ lineCount }})</span>
            </button>
        </header>

        <!-- Floor -->
        <main v-if="view === 'floor'" class="flex-1 p-3">
            <UiEmptyState v-if="!configId" icon="store" :title="t('No open register')" :description="t('Open a session on a register first.')" />
            <UiEmptyState v-else-if="!floors.length" icon="armchair" :title="t('No floors yet')" :description="t('A manager adds floors and tables from the back office.')" />
            <template v-else>
                <div v-if="floors.length > 1" class="mb-3 flex gap-2 overflow-x-auto">
                    <button v-for="f in floors" :key="f.id" type="button" class="min-h-touch shrink-0 rounded-control border px-4 text-sm font-medium" :class="f.id === floorId ? 'border-primary bg-primary/10 text-primary' : 'border-line bg-surface'" @click="floorId = f.id">{{ f.name }}</button>
                </div>
                <FloorView v-if="floor" :tables="floor.tables" :markers="floor.markers ?? []" :tickets="byTable" :now="now" compact @tap="tapTable" />
            </template>
        </main>

        <!-- Menu -->
        <main v-else-if="view === 'menu'" class="flex-1">
            <div class="sticky top-[57px] z-10 space-y-2 border-b border-line bg-bg p-3">
                <UiInput v-model="search" :placeholder="t('Search products')" />
                <div v-if="!search" class="flex gap-2 overflow-x-auto pb-1">
                    <button type="button" class="shrink-0 rounded-full border px-3 py-1.5 text-sm" :class="!category ? 'border-primary bg-primary/10 text-primary' : 'border-line bg-surface'" @click="category = null">{{ t('All') }}</button>
                    <button v-for="c in catalog.categories" :key="c.id" type="button" class="shrink-0 rounded-full border px-3 py-1.5 text-sm" :class="category === c.id ? 'border-primary bg-primary/10 text-primary' : 'border-line bg-surface'" @click="category = c.id">{{ c.name }}</button>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-3">
                <button v-for="p in shown" :key="p.id" type="button" class="relative flex min-h-20 flex-col justify-between rounded-card border bg-surface p-3 text-start shadow-card active:scale-[.98]" :class="[inBill[p.id] ? 'border-primary' : 'border-line', { 'opacity-50': p.available === false }]" @click="add(p)">
                    <span v-if="inBill[p.id]" class="num absolute -top-2 end-2 rounded-full bg-primary px-2 text-xs font-semibold text-primary-fg">{{ inBill[p.id] }}</span>
                    <span class="font-medium leading-tight">{{ p.name }}</span>
                    <span class="num mt-1 text-sm text-muted">{{ money(p.price) }}</span>
                    <span v-if="p.available === false" class="mt-1 text-xs font-semibold text-danger">{{ t('Sold out') }}</span>
                </button>
            </div>
        </main>

        <!-- Bill -->
        <main v-else class="flex flex-1 flex-col">
            <div class="flex items-center gap-2 border-b border-line bg-surface px-3 py-2 text-sm">
                <span class="text-muted">{{ t('Guests') }}</span>
                <button type="button" class="rounded-control border border-line p-1.5" :aria-label="t('Less')" @click="ticket.guests = Math.max(0, ticket.guests - 1)"><UiIcon name="minus" class="h-4 w-4" /></button>
                <span class="num w-6 text-center font-semibold">{{ ticket.guests }}</span>
                <button type="button" class="rounded-control border border-line p-1.5" :aria-label="t('More')" @click="ticket.guests++"><UiIcon name="plus" class="h-4 w-4" /></button>
                <UiButton variant="secondary" size="sm" icon="plus" class="ms-auto" @click="view = 'menu'">{{ t('Add items') }}</UiButton>
            </div>
            <UiEmptyState v-if="!ticket.lines.length" icon="utensils" :title="t('The bill is empty')" :description="t('Add items from the menu.')" />
            <ul class="flex-1 divide-y divide-line">
                <li v-for="line in ticket.lines" :key="line.key" class="flex items-start gap-2 bg-surface px-3 py-2">
                    <button type="button" class="min-w-0 flex-1 text-start" @click="noteLine = line">
                        <div class="font-medium">{{ line.name }}</div>
                        <div v-if="line.options?.length" class="text-sm text-muted">{{ line.options.map((o) => o.name).join('، ') }}</div>
                        <div v-if="line.note" class="text-sm text-warning">{{ line.note }}</div>
                        <div class="num text-xs text-muted">
                            {{ money(line.unit_price) }}
                            <span v-if="parseFloat(line.sent) > 0" class="ms-1 text-success">· {{ t('Sent') }} {{ parseFloat(line.sent) }}</span>
                            <span v-if="parseFloat(line.quantity) > parseFloat(line.sent ?? 0)" class="ms-1 text-warning">· {{ t('New') }} {{ parseFloat(line.quantity) - parseFloat(line.sent ?? 0) }}</span>
                        </div>
                    </button>
                    <div class="flex items-center gap-1">
                        <button type="button" class="rounded-control border border-line p-2" :aria-label="t('Less')" @click="step(line, -1)"><UiIcon name="minus" class="h-4 w-4" /></button>
                        <span class="num w-7 text-center font-semibold">{{ parseFloat(line.quantity) }}</span>
                        <button type="button" class="rounded-control border border-line p-2" :aria-label="t('More')" @click="step(line, 1)"><UiIcon name="plus" class="h-4 w-4" /></button>
                    </div>
                </li>
            </ul>
            <footer class="sticky bottom-0 space-y-2 border-t border-line bg-surface p-3">
                <div class="flex items-center justify-between text-lg font-semibold"><span>{{ t('Total') }}</span><span class="num">{{ money(total) }}</span></div>
                <div class="flex gap-2">
                    <UiButton variant="secondary" size="lg" icon="save" :disabled="!dirty || busy" @click="save(false)">{{ t('Save') }}</UiButton>
                    <UiButton size="lg" icon="send" class="flex-1" :disabled="(!unsent && !dirty) || busy" :loading="busy" @click="save(true)">
                        {{ t('Send to kitchen') }}<span v-if="unsent" class="num ms-1">({{ unsent }})</span>
                    </UiButton>
                </div>
            </footer>
        </main>

        <UiModal :model-value="!!chooser" :title="chooser?.table.name" @update:model-value="chooser = null">
            <div class="space-y-2">
                <button v-for="b in chooser?.bills ?? []" :key="b.uuid" type="button" class="flex w-full items-center justify-between rounded-control border border-line px-3 py-3 hover:border-primary" @click="openTicket(b.uuid)">
                    <span class="font-medium">{{ b.name }}</span><span class="num">{{ money(b.total) }}</span>
                </button>
                <UiButton variant="ghost" icon="plus" class="w-full" @click="newBillAt(chooser.table)">{{ t('New bill at this table') }}</UiButton>
            </div>
        </UiModal>

        <UiModal :model-value="!!noteLine" :title="noteLine?.name" @update:model-value="noteLine = null">
            <UiInput v-if="noteLine" v-model="noteLine.note" :label="t('Note for the kitchen')" :disabled="parseFloat(noteLine.sent ?? 0) > 0" :placeholder="t('For example no onions')" />
            <p v-if="noteLine && parseFloat(noteLine.sent ?? 0) > 0" class="mt-2 text-sm text-muted">{{ t('This line was sent already. Add the item again with a note.') }}</p>
            <template #footer><UiButton @click="noteLine = null">{{ t('Done') }}</UiButton></template>
        </UiModal>

        <OptionPicker :product="picker?.product" :groups="picker?.groups" @done="pickerDone" />
        <UiToaster />
    </div>
</template>
