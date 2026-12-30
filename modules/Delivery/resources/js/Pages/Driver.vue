<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiEmptyState, UiIcon, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** The driver's phone: today's trips with the address, a call button, the cash to collect, and "delivered". */
const props = defineProps({ driver: Object, runs: Array });
const { t } = useTrans();
const { money } = useMoney();
const runs = ref(props.runs);
const busy = ref(null);
const online = ref(true);
const active = computed(() => runs.value.filter((r) => !r.delivered_at));
const done = computed(() => runs.value.filter((r) => r.delivered_at));
const cash = computed(() => done.value.reduce((s, r) => s + (r.to_collect ?? 0), 0));
const mapLink = (r) => (r.lat && r.lng ? `https://maps.google.com/?q=${r.lat},${r.lng}` : `https://maps.google.com/?q=${encodeURIComponent(r.address ?? '')}`);
const time = (iso) => new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

async function refresh() {
    try {
        runs.value = (await axios.get(route('driver.runs'))).data.runs;
        online.value = true;
    } catch (e) {
        if (!e.response) online.value = false;
    }
}
async function delivered(run) {
    busy.value = run.uuid;
    try {
        runs.value = (await axios.post(route('driver.delivered', run.uuid))).data.runs;
    } catch (e) {
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: e.response?.data?.message ?? t('No connection: try again.') } }));
    } finally {
        busy.value = null;
    }
}
let timer;
onMounted(() => (timer = setInterval(() => document.visibilityState === 'visible' && refresh(), 20000)));
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head :title="t('Driver')" />
    <div class="mx-auto flex min-h-screen max-w-xl flex-col bg-bg text-ink">
        <header class="on-wall sticky top-0 z-20 flex items-center gap-2 rounded-b-[1.5rem] bg-wall px-3 py-3">
            <Link :href="route('dashboard')" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Back')"><UiIcon name="arrow-left" class="rtl:rotate-180" /></Link>
            <div class="min-w-0 flex-1">
                <div class="truncate font-semibold">{{ t('My deliveries') }}</div>
                <div class="truncate text-xs text-muted">{{ driver?.name }}</div>
            </div>
            <span v-if="!online" class="text-danger"><UiIcon name="wifi-off" :size="18" /></span>
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('Refresh')" @click="refresh"><UiIcon name="refresh-cw" :size="18" /></button>
        </header>

        <main class="flex-1 space-y-3 p-3">
            <UiEmptyState v-if="!driver" icon="bike" :title="t('You are not set up as a driver')" :description="t('Ask a manager to link your user on the Drivers page.')" />
            <template v-else>
                <div class="flex items-center justify-between rounded-card bg-surface p-3 shadow-card">
                    <span class="text-sm text-muted">{{ t('Cash to hand in') }}</span>
                    <span class="num text-lg font-semibold">{{ money(cash) }}</span>
                </div>
                <UiEmptyState v-if="!active.length" icon="package-check" :title="t('No deliveries right now')" />
                <article v-for="r in active" :key="r.uuid" class="rounded-card border border-line bg-surface p-3 shadow-card">
                    <div class="flex items-center gap-2">
                        <span class="text-lg font-semibold">{{ r.number }}</span>
                        <span class="text-sm text-muted">{{ r.customer_name }}</span>
                        <span class="num ms-auto text-xs text-muted">{{ time(r.out_at) }}</span>
                    </div>
                    <p class="mt-2 text-sm"><UiIcon name="map-pin" :size="14" class="inline text-muted" /> {{ r.address }}</p>
                    <p v-if="r.note" class="mt-1 rounded-control bg-warning/10 px-2 py-1 text-xs">{{ r.note }}</p>
                    <p class="mt-2 text-sm">{{ r.to_collect ? t('Collect') : t('Paid already') }} <span v-if="r.to_collect" class="num text-lg font-semibold">{{ money(r.to_collect) }}</span></p>
                    <div class="mt-3 grid grid-cols-3 gap-2">
                        <a v-if="r.customer_phone" :href="`tel:${r.customer_phone}`" class="flex min-h-touch items-center justify-center gap-1.5 rounded-control bg-surface-2 text-sm font-medium"><UiIcon name="phone" :size="16" /> {{ t('Call') }}</a>
                        <a :href="mapLink(r)" target="_blank" rel="noopener" class="flex min-h-touch items-center justify-center gap-1.5 rounded-control bg-surface-2 text-sm font-medium"><UiIcon name="map-pin" :size="16" /> {{ t('Map') }}</a>
                        <UiButton icon="circle-check" :loading="busy === r.uuid" @click="delivered(r)">{{ t('Delivered') }}</UiButton>
                    </div>
                </article>
                <details v-if="done.length" class="rounded-card bg-surface p-3 shadow-card">
                    <summary class="cursor-pointer text-sm font-medium">{{ t('Delivered today') }} ({{ done.length }})</summary>
                    <ul class="mt-2 divide-y divide-line text-sm">
                        <li v-for="r in done" :key="r.uuid" class="flex justify-between py-2"><span>{{ r.number }} · {{ r.customer_name }}</span><span class="num">{{ r.to_collect ? money(r.to_collect) : '—' }}</span></li>
                    </ul>
                </details>
            </template>
        </main>
        <UiToaster />
    </div>
</template>
