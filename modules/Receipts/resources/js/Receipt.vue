<script setup>
// A printable receipt. `receipt` is the plain object built by the cashier
// screen (see buildReceipt in modules/Orders/resources/js/pos/receipt.js).
import { computed } from 'vue';
import { formatMoney } from '@/pos-app/engine/money';
import { qrSvg } from './qr';

const props = defineProps({
    receipt: { type: Object, required: true },
    labels: { type: Object, default: () => ({}) },
});
const r = computed(() => props.receipt);
const L = (key, fallback) => props.labels[key] ?? fallback;
const m = (v) => formatMoney(v, r.value.currency.decimals, '', 'en');
const qty = (q) => String(parseFloat(q));
const qr = computed(() => (r.value.zatca ? qrSvg(r.value.zatca) : r.value.show_qr ? qrSvg(r.value.number) : null));
</script>

<template>
    <div class="receipt" :class="`receipt-${r.width}`" :dir="r.dir">
        <div class="center">
            <img v-if="r.company.logo" :src="r.company.logo" class="logo" alt="" />
            <p class="title">{{ r.company.name }}</p>
            <p v-if="r.company.address">{{ r.company.address }}</p>
            <p v-if="r.company.phone" dir="ltr">{{ r.company.phone }}</p>
            <p v-if="r.company.tax_id">{{ L('tax_id', 'Tax no.') }} {{ r.company.tax_id }}</p>
            <p v-if="r.header" class="pre">{{ r.header }}</p>
        </div>
        <p v-if="r.copy" class="center bold">*** {{ L('copy', 'COPY') }} ***</p>
        <p v-if="r.is_refund" class="center bold">{{ L('refund', 'REFUND') }}<span v-if="r.refund_of"> · {{ r.refund_of }}</span></p>
        <div class="row small"><span>{{ r.number }}</span><span dir="ltr">{{ r.date }}</span></div>
        <div class="row small"><span>{{ L('cashier', 'Cashier') }}: {{ r.cashier }}</span><span v-if="r.customer">{{ r.customer }}</span></div>
        <p v-if="r.order_type" class="center bold">{{ r.order_type }}</p>
        <hr />
        <div v-for="(line, i) in r.lines" :key="i" class="line">
            <p class="bold">{{ line.name }}</p>
            <div class="row">
                <span class="num">{{ qty(line.quantity) }} × {{ m(line.unit_price) }}</span>
                <span class="num">{{ m(line.total) }}</span>
            </div>
            <p v-if="line.discount" class="small">{{ L('discount', 'Discount') }} −{{ m(line.discount) }}</p>
            <p v-if="line.note" class="small">{{ line.note }}</p>
            <p v-for="serial in line.serials ?? []" :key="serial" class="small">{{ L('serial', 'S/N') }} <span dir="ltr">{{ serial }}</span></p>
            <p v-if="line.warranty" class="small">{{ L('warranty', 'Warranty until') }} <span dir="ltr">{{ line.warranty }}</span></p>
        </div>
        <hr />
        <div v-if="r.show_taxes && r.tax" class="row"><span>{{ L('subtotal', 'Subtotal') }}</span><span class="num">{{ m(r.subtotal) }}</span></div>
        <template v-if="r.show_taxes">
            <div v-for="t in r.taxes" :key="t.name" class="row small"><span>{{ t.name }}</span><span class="num">{{ m(t.amount) }}</span></div>
        </template>
        <div v-if="r.discount" class="row small"><span>{{ L('discounts', 'Discounts') }}</span><span class="num">−{{ m(r.discount) }}</span></div>
        <div v-if="r.service" class="row small"><span>{{ L('service', 'Service') }}</span><span class="num">{{ m(r.service) }}</span></div>
        <div v-if="r.rounding" class="row small"><span>{{ L('rounding', 'Rounding') }}</span><span class="num">{{ m(r.rounding) }}</span></div>
        <div class="row total"><span>{{ L('total', 'TOTAL') }}</span><span class="num">{{ m(r.total) }} {{ r.currency.symbol }}</span></div>
        <div v-for="(p, i) in r.payments" :key="i" class="row"><span>{{ p.name }}</span><span class="num">{{ m(p.tendered ?? p.amount) }}</span></div>
        <div v-if="r.tip" class="row"><span>{{ L('tip', 'Tip') }}</span><span class="num">{{ m(r.tip) }}</span></div>
        <div v-if="r.change" class="row bold"><span>{{ L('change', 'Change') }}</span><span class="num">{{ m(r.change) }}</span></div>
        <div v-for="(block, i) in r.blocks ?? []" :key="`b${i}`" class="center small pre">{{ block }}</div>
        <div v-if="qr" class="center qr" v-html="qr" />
        <p v-if="r.footer" class="center pre">{{ r.footer }}</p>
    </div>
</template>

<style>
.receipt { font-family: 'IBM Plex Sans Arabic', 'Inter', system-ui, sans-serif; color: #000; background: #fff; font-size: 12px; line-height: 1.35; padding: 8px; }
.receipt-80 { width: 72mm; }
.receipt-58 { width: 48mm; font-size: 11px; }
.receipt p { margin: 0; }
.receipt .center { text-align: center; }
.receipt .title { font-size: 16px; font-weight: 700; margin-bottom: 2px; }
.receipt .bold { font-weight: 600; }
.receipt .small { font-size: 0.9em; }
.receipt .pre { white-space: pre-line; }
.receipt .row { display: flex; justify-content: space-between; gap: 8px; }
.receipt .num { font-variant-numeric: tabular-nums; font-family: 'Inter', system-ui, sans-serif; white-space: nowrap; }
.receipt .line { margin-bottom: 4px; }
.receipt .total { font-size: 15px; font-weight: 700; margin: 4px 0; }
.receipt hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
.receipt .logo { max-height: 48px; margin: 0 auto 4px; }
.receipt .qr svg { width: 96px; height: 96px; margin: 6px auto; }
</style>
