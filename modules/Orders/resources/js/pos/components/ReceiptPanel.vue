<script setup>
import { inject, onMounted } from 'vue';
import { UiButton, UiIcon } from '@/ui/components';
import Receipt from '@modules/Receipts/resources/js/Receipt.vue';
import { printReceipt } from '@modules/Receipts/resources/js/print';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ receipt: Object, labels: Object, autoPrint: Boolean });
const emit = defineEmits(['next']);
const { t } = useTrans();
const { money } = useMoney();
const extensions = inject('posExtensions', []);
const print = () => printReceipt(props.receipt, props.labels);
onMounted(() => props.autoPrint && print());

function onKey(e) {
    if (e.key === 'Enter') emit('next');
}
onMounted(() => window.addEventListener('keydown', onKey, { once: true }));
</script>

<template>
    <div class="flex h-full flex-col items-center gap-6 overflow-y-auto bg-bg p-6">
        <div class="text-center">
            <span class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-success/15 text-success"><UiIcon name="check" :size="30" /></span>
            <p class="text-2xl font-bold">{{ receipt.is_refund ? t('Refund done') : t('Payment successful') }}</p>
            <p v-if="receipt.change" class="num mt-1 text-lg">{{ t('Change') }}: <span class="font-bold text-success">{{ money(receipt.change) }}</span></p>
        </div>
        <div class="flex gap-3">
            <UiButton variant="secondary" size="touch" icon="printer" @click="print">{{ t('Print receipt') }}</UiButton>
            <UiButton size="touch" icon="plus" @click="emit('next')">{{ t('New order') }}</UiButton>
        </div>
        <template v-for="ext in extensions" :key="ext.key"><component :is="ext.ReceiptActions" v-if="ext.ReceiptActions" :receipt="receipt" /></template>
        <div class="rounded-card bg-white shadow-pop"><Receipt :receipt="receipt" :labels="labels" /></div>
    </div>
</template>
