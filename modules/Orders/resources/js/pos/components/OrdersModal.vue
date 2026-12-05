<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { UiBadge, UiButton, UiIcon, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { usePos } from '../store';

// Past orders of this register: find by number (or scan the receipt QR), reprint, refund.
const open = defineModel({ type: Boolean });
const emit = defineEmits(['reprint', 'refund']);
const pos = usePos();
const { t } = useTrans();
const { money } = useMoney();
const q = ref('');
const list = ref([]);
const order = ref(null);
const loading = ref(false);

async function search() {
    loading.value = true;
    try {
        const { data } = await axios.get(route('pos.orders.search'), { params: { config: pos.config.id, q: q.value } });
        list.value = data.orders;
    } finally {
        loading.value = false;
    }
}
async function show(id) {
    const { data } = await axios.get(route('pos.orders.show', id));
    order.value = data.order;
}
let timer;
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(search, 250);
});
watch(open, (v) => v && ((order.value = null), (q.value = ''), search()));
const refundable = (o) => !o.is_refund && o.lines.some((l) => parseFloat(l.refundable) > 0);
</script>

<template>
    <UiModal v-model="open" :title="t('Orders')" size="xl">
        <div class="grid min-h-[60vh] gap-4 md:grid-cols-[18rem_1fr]">
            <div class="flex min-h-0 flex-col gap-3">
                <UiInput v-model="q" :placeholder="t('Order number')" autofocus />
                <div class="min-h-0 flex-1 space-y-1 overflow-y-auto">
                    <button v-for="o in list" :key="o.id" type="button" class="flex w-full items-center justify-between rounded-control px-3 py-2 text-start text-sm" :class="order?.id === o.id ? 'bg-primary/10' : 'hover:bg-surface-2'" @click="show(o.id)">
                        <span>
                            <span class="num block font-medium">{{ o.number }}</span>
                            <span class="num text-xs text-muted">{{ new Date(o.ordered_at).toLocaleString() }}</span>
                        </span>
                        <span class="num font-semibold" :class="{ 'text-danger': o.is_refund }">{{ money(o.total) }}</span>
                    </button>
                    <p v-if="!list.length && !loading" class="py-6 text-center text-sm text-muted">{{ t('No orders found') }}</p>
                </div>
            </div>
            <div v-if="order" class="rounded-card border border-line p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="num text-lg font-semibold">{{ order.number }}</p>
                        <p class="text-sm text-muted">{{ order.cashier }} · {{ new Date(order.ordered_at).toLocaleString() }}</p>
                    </div>
                    <UiBadge v-if="order.is_refund" tone="danger">{{ t('Refund') }} · {{ order.refund_of }}</UiBadge>
                </div>
                <div v-for="l in order.lines" :key="l.id" class="flex justify-between border-b border-line/60 py-2 text-sm last:border-0">
                    <span>{{ l.name }} <span class="num text-muted">× {{ parseFloat(l.quantity) }}</span></span>
                    <span class="num">{{ money(l.total) }}</span>
                </div>
                <div class="mt-2 flex justify-between text-lg font-bold"><span>{{ t('Total') }}</span><span class="num">{{ money(order.total) }}</span></div>
                <p v-if="order.refunds.length" class="mt-2 text-sm text-warning"><UiIcon name="undo-2" :size="14" class="inline" /> {{ t('Refunded in') }} {{ order.refunds.map((r) => r.number).join(', ') }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <UiButton variant="secondary" icon="printer" @click="emit('reprint', order)">{{ t('Reprint') }}</UiButton>
                    <UiButton v-if="refundable(order)" variant="danger" icon="undo-2" @click="emit('refund', order)">{{ t('Refund') }}</UiButton>
                </div>
            </div>
            <div v-else class="flex items-center justify-center text-muted">{{ t('Pick an order') }}</div>
        </div>
    </UiModal>
</template>
