<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { UiButton, UiIcon, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { minutesSince, useChannels } from './channels';

/** Over the cashier screen: delivery and phone orders, from new to collected. */
const props = defineProps({ view: String });
const c = useChannels();
const { t } = useTrans();
const { money } = useMoney();
const now = ref(Date.now());
const cancelling = ref(null);
const reason = ref('');
const dispatching = ref(null);
const busyOpen = ref(false);
const untilText = (iso) => new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

const tabs = computed(() => [
    { key: 'new', label: t('New'), icon: 'bell' },
    { key: 'kitchen', label: t('In the kitchen'), icon: 'chef-hat' },
    { key: 'ready', label: t('Ready'), icon: 'package-check' },
    { key: 'out', label: t('On the way'), icon: 'bike' },
    { key: 'collect', label: t('To collect'), icon: 'hand-coins' },
]);
const shown = computed(() => c.byStage[c.tab] ?? []);
const visible = computed(() => c.open && props.view === 'order');

let timer;
let clock;
onMounted(() => {
    c.poll();
    timer = setInterval(() => document.visibilityState === 'visible' && c.poll(), c.pollSeconds * 1000);
    clock = setInterval(() => (now.value = Date.now()), 30000);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    clearInterval(clock);
});

const isPickup = (o) => !o.address;
function askCancel(order) {
    cancelling.value = order;
    reason.value = '';
}
async function confirmCancel() {
    const order = cancelling.value;
    cancelling.value = null;
    await c.act(order, 'cancel', { reason: reason.value });
}
function out(order) {
    if (order.channel_kind === 'app' || !c.couriers.length) return c.handOver(order, null);
    dispatching.value = order;
}
async function pickCourier(courier) {
    const order = dispatching.value;
    dispatching.value = null;
    await c.handOver(order, courier);
}
</script>

<template>
    <div v-if="visible" class="absolute inset-0 z-30 flex min-h-0 flex-col bg-bg">
        <div class="flex items-center gap-2 overflow-x-auto border-b border-line bg-surface px-3 py-2">
            <button
                v-for="tab in tabs"
                :key="tab.key"
                type="button"
                class="flex shrink-0 items-center gap-2 rounded-full px-4 py-2 text-sm font-medium"
                :class="c.tab === tab.key ? 'bg-primary text-primary-fg' : 'bg-surface-2 hover:bg-ink/5'"
                @click="c.tab = tab.key"
            >
                <UiIcon :name="tab.icon" :size="16" /> {{ tab.label }}
                <span class="num rounded-full px-1.5 text-xs" :class="c.tab === tab.key ? 'bg-primary-fg/20' : 'bg-ink/10'">{{ c.byStage[tab.key].length }}</span>
            </button>
            <UiButton v-if="c.apps.length" variant="secondary" size="sm" icon="pause" class="ms-auto" :class="{ 'text-warning': c.paused.length }" @click="busyOpen = true">
                {{ c.paused.length ? t('Busy: :n apps paused', { n: c.paused.length }) : t('Kitchen busy?') }}
            </UiButton>
            <UiButton variant="ghost" icon="x" :class="{ 'ms-auto': !c.apps.length }" :title="t('Close')" @click="c.open = false" />
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-3">
            <div v-if="c.tab === 'collect' && c.toCollect.length" class="mb-3 flex flex-wrap gap-2">
                <div v-for="g in c.toCollect" :key="g.courier" class="flex items-center gap-3 rounded-card border border-line bg-surface px-3 py-2 shadow-card">
                    <UiIcon name="bike" :size="16" class="text-muted" />
                    <span class="font-medium">{{ g.courier }}</span>
                    <span class="num text-sm text-muted">{{ g.orders.length }} · {{ money(g.total) }}</span>
                    <UiButton size="sm" icon="hand-coins" @click="c.collectFrom(g)">{{ t('Collect the cash') }}</UiButton>
                </div>
            </div>
            <div v-if="!shown.length" class="py-20 text-center text-muted">
                <UiIcon name="inbox" :size="32" class="mx-auto mb-2" />
                {{ t('No orders here') }}
            </div>
            <div class="grid grid-cols-[repeat(auto-fill,minmax(18rem,1fr))] gap-3">
                <article v-for="o in shown" :key="o.uuid" class="flex flex-col rounded-card border border-line bg-surface shadow-card" :class="{ 'ring-2 ring-danger': o.state === 'new' }">
                    <header class="flex items-center gap-2 border-b border-line px-3 py-2">
                        <span class="h-2.5 w-2.5 rounded-full" :style="{ background: o.channel_color ?? 'rgb(var(--color-primary))' }" />
                        <span class="font-semibold">{{ o.number }}</span>
                        <span class="text-sm text-muted">{{ o.channel_name }}</span>
                        <span class="num ms-auto text-xs text-muted"><UiIcon name="clock" :size="12" class="inline" /> {{ minutesSince(o.placed_at, now) }} {{ t('min') }}</span>
                    </header>
                    <div class="space-y-1 px-3 py-2 text-sm">
                        <p v-if="o.customer_name || o.customer_phone" class="font-medium">{{ o.customer_name }} <a v-if="o.customer_phone" :href="`tel:${o.customer_phone}`" class="num text-primary">{{ o.customer_phone }}</a></p>
                        <p v-if="o.address" class="text-muted"><UiIcon name="map-pin" :size="12" class="inline" /> {{ o.address }}</p>
                        <p v-else class="text-muted">{{ t('Pickup') }}</p>
                        <p v-if="o.due_at" class="text-warning"><UiIcon name="calendar-clock" :size="12" class="inline" /> {{ new Date(o.due_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</p>
                        <p v-if="o.courier" class="text-muted"><UiIcon name="bike" :size="12" class="inline" /> {{ o.courier }}</p>
                        <ul class="mt-1 divide-y divide-line/60">
                            <li v-for="l in o.lines" :key="l.key" class="flex justify-between gap-2 py-1">
                                <span><span class="num font-semibold">{{ l.quantity }}×</span> {{ l.name }} <span v-if="l.note" class="text-xs text-muted">({{ l.note }})</span></span>
                            </li>
                        </ul>
                        <p v-if="o.note" class="rounded-control bg-warning/10 px-2 py-1 text-xs">{{ o.note }}</p>
                    </div>
                    <footer class="mt-auto flex flex-wrap items-center gap-2 border-t border-line px-3 py-2">
                        <span class="num me-auto font-semibold">{{ money(o.total) }}</span>
                        <span v-if="o.prepaid" class="rounded-full bg-success/10 px-2 py-0.5 text-xs text-success">{{ t('Paid on the app') }}</span>
                        <template v-if="o.state === 'new'">
                            <UiButton size="sm" variant="ghost" icon="x" :disabled="c.busy === o.uuid" @click="askCancel(o)">{{ t('Reject') }}</UiButton>
                            <UiButton size="sm" icon="check" :loading="c.busy === o.uuid" @click="c.act(o, 'accept')">{{ t('Accept') }}</UiButton>
                        </template>
                        <template v-else>
                            <UiButton v-if="o.state === 'accepted'" size="sm" variant="secondary" icon="package-check" :loading="c.busy === o.uuid" @click="c.act(o, 'ready')">{{ t('Ready') }}</UiButton>
                            <UiButton v-if="['accepted', 'ready'].includes(o.state) && !isPickup(o)" size="sm" variant="secondary" icon="bike" :loading="c.busy === o.uuid" @click="out(o)">{{ t('Out for delivery') }}</UiButton>
                            <UiButton v-if="o.state === 'out' || (o.state === 'ready' && isPickup(o))" size="sm" variant="secondary" icon="circle-check" :loading="c.busy === o.uuid" @click="c.act(o, 'delivered')">{{ t('Delivered') }}</UiButton>
                            <UiButton v-if="!o.paid" size="sm" icon="banknote" :disabled="c.busy === o.uuid" @click="c.settle(o)">{{ o.prepaid && o.payment_method_id ? t('Settle') : t('Take payment') }}</UiButton>
                            <UiButton v-if="!o.paid && o.state !== 'out'" size="sm" variant="ghost" icon="x" :title="t('Cancel order')" :disabled="c.busy === o.uuid" @click="askCancel(o)" />
                        </template>
                    </footer>
                </article>
            </div>
        </div>

        <UiModal :model-value="!!cancelling" :title="t('Cancel order')" size="sm" @update:model-value="cancelling = null">
            <p class="mb-3 text-sm text-muted">{{ cancelling?.number }} · {{ cancelling?.channel_name }}</p>
            <UiInput v-model="reason" :label="t('Reason')" :placeholder="t('Out of stock, closed, …')" />
            <template #footer>
                <UiButton variant="ghost" @click="cancelling = null">{{ t('Back') }}</UiButton>
                <UiButton variant="danger" icon="x" @click="confirmCancel">{{ t('Cancel order') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!dispatching" :title="t('Who takes it?')" size="sm" @update:model-value="dispatching = null">
            <div class="grid gap-2">
                <button v-for="d in c.couriers" :key="d.id" type="button" class="flex items-center justify-between rounded-control border border-line px-3 py-3 text-start hover:border-primary" @click="pickCourier(d)">
                    <span class="font-medium"><UiIcon name="bike" :size="16" class="inline" /> {{ d.name }}</span>
                    <span class="text-xs text-muted">{{ d.out ? `${d.out} ${t('on the way')}` : t('Free') }}</span>
                </button>
            </div>
        </UiModal>
        <UiModal v-model="busyOpen" :title="t('Pause delivery apps')" size="sm">
            <p class="mb-3 text-sm text-muted">{{ t('A paused app takes no new orders; customers see the shop as busy. Phone orders still come in.') }}</p>
            <ul class="space-y-3">
                <li v-for="ch in c.apps" :key="ch.id" class="rounded-control border border-line p-3">
                    <div class="mb-2 flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full" :style="{ background: ch.color ?? 'rgb(var(--color-primary))' }" />
                        <span class="font-medium">{{ ch.name }}</span>
                        <span v-if="ch.paused_until && new Date(ch.paused_until) > new Date()" class="ms-auto text-xs text-warning">{{ t('Paused until :time', { time: untilText(ch.paused_until) }) }}</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <UiButton v-for="m in [15, 30, 60]" :key="m" size="sm" variant="secondary" @click="c.pause(ch, m)">{{ t(':n min', { n: m }) }}</UiButton>
                        <UiButton v-if="ch.paused_until && new Date(ch.paused_until) > new Date()" size="sm" variant="success" icon="play" @click="c.pause(ch, 0)">{{ t('Open again') }}</UiButton>
                    </div>
                </li>
            </ul>
        </UiModal>
    </div>
</template>
