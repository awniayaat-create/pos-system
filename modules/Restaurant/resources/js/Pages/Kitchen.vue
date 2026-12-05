<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiEmptyState, UiIcon } from '@/ui/components';
import UiToaster from '@/ui/components/UiToaster.vue';
import { useTrans } from '@/Composables/useTrans';

/**
 * Kitchen display: one card per ticket, oldest first. Tap an item to strike it,
 * "Ready" tells the waiter and the cashier's floor plan, "Served" clears it.
 */
const props = defineProps({ stations: Array });
const { t } = useTrans();

const saved = localStorage.getItem('kds.station');
const station = ref(saved ?? 'all');
const tickets = ref([]);
const now = ref(Date.now());
const online = ref(true);
const showServed = ref(false);
let poll = null;
let clock = null;
let known = null;

const tabs = computed(() => [{ id: 'all', name: t('All stations') }, ...props.stations.map((s) => ({ id: String(s.id), name: s.name }))]);
const active = computed(() => tickets.value.filter((x) => x.state !== 'served'));
const served = computed(() => tickets.value.filter((x) => x.state === 'served').reverse());
const counts = computed(() => ({ new: active.value.filter((x) => x.state === 'new').length, ready: active.value.filter((x) => x.state === 'ready').length }));

function minutes(iso) {
    return Math.max(0, Math.floor((now.value - new Date(iso).getTime()) / 60000));
}
function urgency(ticket) {
    if (ticket.state === 'ready') return 'border-success';
    const m = minutes(ticket.created_at);
    return m >= 20 ? 'border-danger' : m >= 10 ? 'border-warning' : 'border-line';
}
function headerTone(ticket) {
    if (ticket.state === 'ready') return 'bg-success text-white';
    const m = minutes(ticket.created_at);
    return m >= 20 ? 'bg-danger text-white' : m >= 10 ? 'bg-warning text-white' : 'bg-surface-2';
}

function beep() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.2, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc.connect(gain).connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.4);
    } catch {
        // No sound without a user gesture first; the card still shows.
    }
}

async function load() {
    try {
        const { data } = await axios.get(route('kitchen.tickets'), { params: { station: station.value === 'all' ? null : station.value } });
        const ids = new Set(data.tickets.map((x) => x.id));
        if (known && data.tickets.some((x) => x.state === 'new' && !known.has(x.id))) beep();
        known = ids;
        tickets.value = data.tickets;
        online.value = true;
    } catch {
        online.value = false;
    }
}
function pick(id) {
    station.value = id;
    localStorage.setItem('kds.station', id);
    known = null;
    load();
}
function replace(ticket) {
    const i = tickets.value.findIndex((x) => x.id === ticket.id);
    if (i >= 0) tickets.value[i] = ticket;
}
async function setState(ticket, state) {
    const { data } = await axios.post(route('kitchen.state', ticket.id), { state });
    replace(data.ticket);
}
async function toggleItem(ticket, index) {
    ticket.items[index].done = !ticket.items[index].done;
    const { data } = await axios.post(route('kitchen.item', [ticket.id, index]));
    replace(data.ticket);
}
function fullScreen() {
    document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen?.();
}
const qty = (q) => String(parseFloat(q));

onMounted(() => {
    load();
    poll = setInterval(load, 4000);
    clock = setInterval(() => (now.value = Date.now()), 15000);
});
onBeforeUnmount(() => {
    clearInterval(poll);
    clearInterval(clock);
});
</script>

<template>
    <Head :title="t('Kitchen screen')" />
    <div class="flex min-h-screen flex-col bg-bg text-ink">
        <header class="flex flex-wrap items-center gap-2 border-b border-line bg-surface px-4 py-2">
            <Link :href="route('dashboard')" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')"><UiIcon name="arrow-left" class="rtl:rotate-180" /></Link>
            <UiIcon name="chef-hat" class="text-primary" />
            <h1 class="me-2 text-lg font-semibold">{{ t('Kitchen screen') }}</h1>
            <nav class="flex flex-wrap gap-1">
                <button
                    v-for="tab in tabs" :key="tab.id" type="button"
                    class="min-h-touch rounded-control px-4 text-sm font-medium"
                    :class="station === tab.id ? 'bg-primary text-primary-fg' : 'hover:bg-ink/5'"
                    @click="pick(tab.id)"
                >{{ tab.name }}</button>
            </nav>
            <div class="ms-auto flex items-center gap-3 text-sm">
                <span v-if="!online" class="flex items-center gap-1 text-danger"><UiIcon name="wifi-off" class="h-4 w-4" />{{ t('Offline') }}</span>
                <span class="num">{{ t('New') }}: <b>{{ counts.new }}</b></span>
                <span class="num">{{ t('Ready') }}: <b>{{ counts.ready }}</b></span>
                <UiButton variant="ghost" size="sm" icon="history" @click="showServed = !showServed">{{ t('Served') }}</UiButton>
                <UiButton variant="ghost" size="sm" icon="maximize" :aria-label="t('Full screen')" @click="fullScreen" />
            </div>
        </header>

        <main class="flex-1 p-4">
            <UiEmptyState v-if="!active.length" icon="chef-hat" :title="t('No orders waiting')" :description="t('New orders show here as soon as they are sent.')" />
            <div class="grid grid-cols-[repeat(auto-fill,minmax(16rem,1fr))] items-start gap-4">
                <article v-for="ticket in active" :key="ticket.id" class="overflow-hidden rounded-card border-2 bg-surface shadow-card" :class="urgency(ticket)">
                    <div class="flex items-center justify-between gap-2 px-3 py-2" :class="headerTone(ticket)">
                        <div>
                            <div class="text-lg font-bold">{{ ticket.table }}</div>
                            <div class="text-xs opacity-80">#{{ ticket.number }}<template v-if="ticket.waiter"> · {{ ticket.waiter }}</template><template v-if="station === 'all' && ticket.station"> · {{ ticket.station }}</template></div>
                        </div>
                        <div class="num flex items-center gap-1 text-lg font-semibold"><UiIcon name="clock" class="h-4 w-4" />{{ minutes(ticket.created_at) }}′</div>
                    </div>
                    <ul class="divide-y divide-line">
                        <li v-for="(item, i) in ticket.items" :key="i">
                            <button type="button" class="flex w-full items-start gap-3 px-3 py-2 text-start" :class="{ 'opacity-40': item.done }" @click="toggleItem(ticket, i)">
                                <span class="num min-w-8 text-lg font-bold" :class="item.void ? 'text-danger' : ''">{{ item.void ? '' : '×' }}{{ qty(item.quantity) }}</span>
                                <span class="flex-1">
                                    <span class="block text-base font-medium" :class="{ 'line-through': item.done || item.void, 'text-danger': item.void }">
                                        {{ item.name }}<span v-if="item.void" class="ms-1 text-xs font-semibold uppercase">({{ t('Cancelled') }})</span>
                                    </span>
                                    <span v-if="item.options?.length" class="block text-sm text-muted">{{ item.options.join('، ') }}</span>
                                    <span v-if="item.note" class="mt-0.5 block rounded bg-warning/15 px-1.5 text-sm font-medium">{{ item.note }}</span>
                                </span>
                            </button>
                        </li>
                    </ul>
                    <div class="p-2">
                        <UiButton v-if="ticket.state === 'new'" variant="success" size="lg" icon="check" class="w-full" @click="setState(ticket, 'ready')">{{ t('Ready') }}</UiButton>
                        <div v-else class="flex gap-2">
                            <UiButton variant="secondary" icon="rotate-ccw" :aria-label="t('Back to preparing')" @click="setState(ticket, 'new')" />
                            <UiButton size="lg" icon="concierge-bell" class="flex-1" @click="setState(ticket, 'served')">{{ t('Served') }}</UiButton>
                        </div>
                    </div>
                </article>
            </div>

            <section v-if="showServed" class="mt-8">
                <h2 class="mb-2 text-sm font-semibold text-muted">{{ t('Served in the last 10 minutes') }}</h2>
                <p v-if="!served.length" class="text-sm text-muted">—</p>
                <div class="flex flex-wrap gap-2">
                    <button v-for="ticket in served" :key="ticket.id" type="button" class="rounded-control border border-line bg-surface px-3 py-2 text-sm hover:border-primary" @click="setState(ticket, 'ready')">
                        <UiIcon name="rotate-ccw" class="me-1 inline h-4 w-4" />{{ ticket.table }} · #{{ ticket.number }}
                    </button>
                </div>
            </section>
        </main>
        <UiToaster />
    </div>
</template>
