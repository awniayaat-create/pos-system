<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiPageHeader } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** Ready orders on one side, drivers and what they carry on the other. Tap an order, then a driver. */
const props = defineProps({ orders: Array, drivers: Array });
const { t } = useTrans();
const { money } = useMoney();
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));
const orders = ref(props.orders);
const drivers = ref(props.drivers);
const picked = ref(null);
const busy = ref(false);
const now = ref(Date.now());

const waiting = computed(() => orders.value.filter((o) => o.state !== 'out'));
const out = computed(() => orders.value.filter((o) => o.state === 'out'));
const minutes = (iso) => Math.max(0, Math.floor((now.value - new Date(iso).getTime()) / 60000));
const stateLabel = { new: 'New', accepted: 'In the kitchen', ready: 'Ready', out: 'On the way' };

async function refresh() {
    try {
        const { data } = await axios.get(route('delivery.dispatch.state'));
        orders.value = data.orders;
        drivers.value = data.drivers;
    } catch {
        // quiet
    }
}
async function assign(driver) {
    if (!picked.value) return;
    busy.value = true;
    try {
        await axios.post(route('pos.delivery.assign', picked.value.uuid), { driver_id: driver.id });
        toast('success', `${picked.value.number} → ${driver.name}`);
        picked.value = null;
        await refresh();
    } catch (e) {
        toast('error', e.response?.data?.message ?? t('No connection: try again.'));
    } finally {
        busy.value = false;
    }
}
async function delivered(order) {
    await axios.post(route('pos.delivery.delivered', order.uuid));
    await refresh();
}
let timer;
onMounted(() => (timer = setInterval(() => {
    now.value = Date.now();
    if (document.visibilityState === 'visible') refresh();
}, 15000)));
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head :title="t('Dispatch')" />
    <AdminLayout :title="t('Dispatch')">
        <UiPageHeader :title="t('Dispatch')" :description="t('Tap an order, then the driver who takes it. Cash orders show what the driver collects.')" />
        <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
            <div class="space-y-4">
                <UiCard :padded="false">
                    <h2 class="border-b border-line p-4 font-semibold">{{ t('Waiting for a driver') }} <span class="num text-muted">({{ waiting.length }})</span></h2>
                    <UiEmptyState v-if="!waiting.length" icon="package-check" :title="t('Nothing waiting')" />
                    <ul class="divide-y divide-line">
                        <li v-for="o in waiting" :key="o.uuid">
                            <button type="button" class="flex w-full flex-wrap items-center gap-3 px-4 py-3 text-start hover:bg-ink/5" :class="{ 'bg-primary/10 ring-2 ring-inset ring-primary': picked?.uuid === o.uuid }" @click="picked = picked?.uuid === o.uuid ? null : o">
                                <span class="font-semibold">{{ o.number }}</span>
                                <span class="text-sm text-muted">{{ o.channel_name }}</span>
                                <UiBadge :tone="o.state === 'ready' ? 'success' : 'info'">{{ t(stateLabel[o.state]) }}</UiBadge>
                                <span class="min-w-0 flex-1 truncate text-sm"><UiIcon name="map-pin" :size="12" class="inline" /> {{ o.address }}</span>
                                <span class="num text-xs text-muted">{{ minutes(o.placed_at) }} {{ t('min') }}</span>
                                <span class="num font-medium">{{ money(o.total) }}</span>
                                <UiBadge v-if="o.prepaid || o.paid" tone="success">{{ t('Paid') }}</UiBadge>
                            </button>
                        </li>
                    </ul>
                </UiCard>
                <UiCard :padded="false">
                    <h2 class="border-b border-line p-4 font-semibold">{{ t('On the way') }} <span class="num text-muted">({{ out.length }})</span></h2>
                    <ul class="divide-y divide-line">
                        <li v-for="o in out" :key="o.uuid" class="flex flex-wrap items-center gap-3 px-4 py-3">
                            <span class="font-semibold">{{ o.number }}</span>
                            <span class="text-sm"><UiIcon name="bike" :size="14" class="inline" /> {{ o.courier }}</span>
                            <span class="min-w-0 flex-1 truncate text-sm text-muted">{{ o.address }}</span>
                            <UiButton size="sm" variant="secondary" icon="circle-check" @click="delivered(o)">{{ t('Delivered') }}</UiButton>
                        </li>
                    </ul>
                </UiCard>
            </div>

            <UiCard :padded="false">
                <h2 class="border-b border-line p-4 font-semibold">{{ t('Drivers') }}</h2>
                <UiEmptyState v-if="!drivers.length" icon="bike" :title="t('No drivers yet')" :description="t('Add them on the Drivers page.')" />
                <ul class="divide-y divide-line">
                    <li v-for="d in drivers" :key="d.id">
                        <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-start" :class="picked ? 'hover:bg-primary/10' : 'cursor-default'" :disabled="!picked || busy" @click="assign(d)">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full" :class="d.out ? 'bg-warning/15 text-warning' : 'bg-success/15 text-success'"><UiIcon name="bike" :size="18" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{ d.name }}</span>
                                <span class="block text-xs text-muted">{{ d.out ? `${d.out} ${t('on the way')}` : t('Free') }} · {{ d.delivered }} {{ t('delivered') }}<template v-if="d.minutes !== null"> · ~{{ d.minutes }} {{ t('min') }}</template></span>
                            </span>
                            <span v-if="d.cash" class="num text-sm font-semibold text-warning" :title="t('Cash with the driver')">{{ money(d.cash) }}</span>
                        </button>
                    </li>
                </ul>
            </UiCard>
        </div>
    </AdminLayout>
</template>
