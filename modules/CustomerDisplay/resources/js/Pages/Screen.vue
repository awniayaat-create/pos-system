<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/** What the customer sees: the order being rung up, then "thank you" and the change. */
const props = defineProps({ register: Object, company: Object, welcome: String, pollUrl: String });
const { t } = useTrans();
const { money } = useMoney();
const state = ref({ status: 'idle', lines: [] });
const list = ref(null);
const clock = ref(new Date());

let channel = null;
let poller = null;
let ticker = null;
function apply(next) {
    if (!next || typeof next !== 'object') return;
    state.value = next;
    // newest line in view
    requestAnimationFrame(() => list.value?.scrollTo({ top: list.value.scrollHeight, behavior: 'smooth' }));
}
async function poll() {
    try {
        const { data } = await axios.get(props.pollUrl);
        apply(data.state);
    } catch {
        // the next poll will do
    }
}
onMounted(() => {
    if (typeof BroadcastChannel !== 'undefined') {
        channel = new BroadcastChannel(`nuqta-display-${props.register.id}`);
        channel.onmessage = (e) => e.data !== 'hello' && apply(e.data);
        channel.postMessage('hello');
    }
    if (props.pollUrl) {
        poll();
        poller = setInterval(poll, 1500);
    }
    ticker = setInterval(() => (clock.value = new Date()), 30000);
});
onBeforeUnmount(() => {
    channel?.close();
    clearInterval(poller);
    clearInterval(ticker);
});
const time = computed(() => clock.value.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }));
const count = computed(() => state.value.lines?.reduce((s, l) => s + parseFloat(l.quantity || 0), 0) ?? 0);
</script>

<template>
    <Head :title="t('Customer display')" />
    <div class="flex h-screen flex-col overflow-hidden bg-bg text-ink">
        <header class="flex items-center justify-between bg-primary px-8 py-4 text-primary-fg">
            <div class="flex items-center gap-3 text-2xl font-bold"><UiIcon name="store" :size="28" /> {{ company.name }}</div>
            <span class="num text-xl opacity-90">{{ time }}</span>
        </header>

        <!-- idle -->
        <div v-if="state.status === 'idle'" class="flex flex-1 flex-col items-center justify-center gap-4 p-8 text-center">
            <p class="text-6xl font-bold text-primary">{{ welcome || t('Welcome') }}</p>
            <p v-if="company.phone" class="num text-2xl text-muted" dir="ltr">{{ company.phone }}</p>
        </div>

        <!-- paid -->
        <div v-else-if="state.status === 'paid'" class="flex flex-1 flex-col items-center justify-center gap-6 p-8 text-center">
            <span class="flex h-28 w-28 items-center justify-center rounded-full bg-success/15 text-success"><UiIcon name="check" :size="64" /></span>
            <p class="text-5xl font-bold">{{ t('Thank you for your visit') }}</p>
            <p class="num text-3xl text-muted">{{ t('Total') }} {{ money(state.total) }}</p>
            <p v-if="state.change" class="num text-4xl font-bold text-success">{{ t('Change') }} {{ money(state.change) }}</p>
        </div>

        <!-- order -->
        <div v-else class="grid min-h-0 flex-1 lg:grid-cols-[1fr_26rem]">
            <div ref="list" class="min-h-0 overflow-y-auto p-6">
                <div v-for="(line, i) in state.lines" :key="i" class="flex items-start justify-between gap-4 border-b border-line py-4 text-2xl">
                    <div>
                        <p class="font-semibold">{{ line.name }}</p>
                        <p v-if="line.note" class="text-lg text-muted">{{ line.note }}</p>
                    </div>
                    <div class="text-end">
                        <p class="num font-semibold">{{ money(line.total) }}</p>
                        <p class="num text-lg text-muted">× {{ line.quantity }}</p>
                    </div>
                </div>
            </div>
            <aside class="flex flex-col justify-end gap-3 border-s border-line bg-surface p-8 text-xl">
                <p v-if="state.order_type" class="rounded-full bg-primary/10 px-4 py-2 text-center font-semibold text-primary">{{ state.order_type }}</p>
                <p v-if="state.customer" class="text-center text-muted">{{ state.customer }}</p>
                <div class="flex justify-between text-muted"><span>{{ t('Items') }}</span><span class="num">{{ count }}</span></div>
                <div v-if="state.discount" class="flex justify-between text-success"><span>{{ t('Discounts') }}</span><span class="num">−{{ money(state.discount) }}</span></div>
                <div v-if="state.service" class="flex justify-between text-muted"><span>{{ t('Service charge') }}</span><span class="num">{{ money(state.service) }}</span></div>
                <div v-if="state.tax" class="flex justify-between text-muted"><span>{{ t('Taxes') }}</span><span class="num">{{ money(state.tax) }}</span></div>
                <div v-if="state.tip" class="flex justify-between text-muted"><span>{{ t('Tip') }}</span><span class="num">{{ money(state.tip) }}</span></div>
                <div class="mt-2 rounded-card bg-primary p-6 text-center text-primary-fg">
                    <p class="text-lg opacity-90">{{ t('Total') }}</p>
                    <p class="num text-6xl font-bold">{{ money(state.total ?? 0) }}</p>
                </div>
            </aside>
        </div>
    </div>
</template>
