<script setup>
import { computed, onBeforeUnmount, onMounted, provide, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { storeToRefs } from 'pinia';
import axios from 'axios';
import { UiIcon, UiMark, UiToaster } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useTheme } from '@/Composables/useTheme';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { printReceipt } from '@modules/Receipts/resources/js/print';
import { usePos } from '../../pos/store';
import { registerOffline } from '../../pos/offline';
import { loadExtensions } from '../../pos/extensions';
import { connectBridge } from '@modules/Receipts/resources/js/bridge';
import { buildReceipt } from '../../pos/receipt';
import { wireSounds } from '../../pos/sounds';
import { useSound } from '@/Composables/useSound';
import SoundButton from '@/Components/SoundButton.vue';
import ProductGrid from '../../pos/components/ProductGrid.vue';
import VariantModal from '../../pos/components/VariantModal.vue';
import OrderPanel from '../../pos/components/OrderPanel.vue';
import PaymentPanel from '../../pos/components/PaymentPanel.vue';
import ReceiptPanel from '../../pos/components/ReceiptPanel.vue';
import OpenSessionPanel from '../../pos/components/OpenSessionPanel.vue';
import CloseSessionModal from '../../pos/components/CloseSessionModal.vue';
import CashMoveModal from '../../pos/components/CashMoveModal.vue';
import OrdersModal from '../../pos/components/OrdersModal.vue';
import PinModal from '../../pos/components/PinModal.vue';
import CustomerModal from '../../pos/components/CustomerModal.vue';
import SoldOutModal from '../../pos/components/SoldOutModal.vue';

const props = defineProps({ config: Object, session: Object, catalog: Object, paymentMethods: Array, settings: Object, cashier: Object, promotions: { type: Array, default: () => [] } });
const page = usePage();
const { t } = useTrans();
const { toggle: toggleTheme } = useTheme();
const { money } = useMoney();
const { can } = useCan();

const pos = usePos();
const sound = useSound();
const stopSounds = wireSounds(pos, sound);
pos.boot({ ...props, settings: { ...props.settings, currency: page.props.app.currency } });
const { session, orders, currentUid, online, pendingCount, rejectedCount, cashier } = storeToRefs(pos);

// Parts other modules add to the screen (tables, …): see pos/extensions.js.
const extensions = loadExtensions(page.props);
for (const ext of extensions) ext.setup?.(pos, page.props);
provide('posExtensions', extensions);

const view = ref('order'); // order | payment | receipt
const mobileTab = ref('products'); // phones: products | cart
const cartCount = computed(() => pos.current?.lines.length ?? 0);
const receipt = ref(null);
const search = ref('');
const searchInput = ref(null);
const menuOpen = ref(false);
const modals = ref({ close: false, cash: false, orders: false, soldOut: false, pin: false, cashierPin: false, customer: false });
const pinRequest = ref({ permission: null, kind: null });

const labels = computed(() => ({
    copy: t('COPY'), refund: t('REFUND'), cashier: t('Cashier'), discount: t('Discount'), discounts: t('Discounts'),
    subtotal: t('Subtotal'), rounding: t('Rounding'), total: t('TOTAL'), change: t('Change'), tax_id: t('Tax no.'),
    service: t('Service charge'), tip: t('Tip'), serial: t('S/N'), warranty: t('Warranty until'),
}));
const receiptContext = (copy = false) => ({ settings: props.settings, config: props.config, currency: page.props.app.currency, dir: page.props.app.dir, copy });

// ---- product search & barcode scanner ----
// Scanners type fast and end with Enter. Anything typed outside a field goes through here.
let scanBuffer = '';
let scanTimer;
function onKeydown(e) {
    if (e.key === 'F2') { e.preventDefault(); searchInput.value?.focus(); return; }
    if (e.key === 'F8' && view.value === 'order' && pos.current?.lines.length) { e.preventDefault(); view.value = 'payment'; return; }
    if (e.target.closest('input, textarea, select, [role=dialog]') || view.value !== 'order') return;
    if (e.key === 'Enter' && scanBuffer.length >= 4) {
        scanned(scanBuffer);
        scanBuffer = '';
        return;
    }
    if (e.key.length === 1 && /[0-9A-Za-z]/.test(e.key)) {
        scanBuffer += e.key;
        clearTimeout(scanTimer);
        scanTimer = setTimeout(() => (scanBuffer = ''), 120);
    }
}
function scanned(code) {
    if (!session.value) return;
    const line = pos.scan(code);
    if (line === 'sold_out') return soldOut();
    if (!line) window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: `${t('Unknown barcode')}: ${code}` } }));
}
function searchEnter() {
    const code = search.value.trim();
    const line = code ? pos.scan(code) : null;
    if (line === 'sold_out') return soldOut();
    if (line) search.value = '';
}
// Weighable products read the scale through the bridge when one is connected.
// Products with options (size, extras) ask for them first.
function soldOut() {
    window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'warning', message: t('This item is sold out.') } }));
}
const variantsOf = ref({ product: null, list: [] });
function pickVariant(product) {
    const list = pos.products.filter((p) => p.parent_id === product.id);
    if (!list.length) return Promise.resolve(product);
    return new Promise((resolve) => {
        variantsOf.value = { product, list, resolve };
    });
}
function variantChosen(v) {
    const { resolve } = variantsOf.value;
    variantsOf.value = { product: null, list: [] };
    resolve?.(v);
}
async function addFromGrid(product) {
    if (product.available === false) return soldOut();
    if (pos.comboPicker) {
        const picks = await pos.comboPicker(product);
        if (picks === null) return; // cancelled
        if (picks) return pos.addCombo(product, picks);
    }
    product = await pickVariant(product);
    if (!product) return; // closed without a choice
    let options = [];
    if (pos.optionPicker) {
        options = await pos.optionPicker(product);
        if (options === null) return; // cancelled
    }
    if (options.length) return pos.addProduct(product, '1', options);
    if (product.weighable && window.posBridge?.info?.scale) {
        try {
            const { grams, stable } = await window.posBridge.readScale();
            if (grams > 0) {
                pos.addProduct(product, String(grams / 1000));
                if (!stable) window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'warning', message: t('The scale was still moving: check the weight.') } }));
                return;
            }
        } catch {
            window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: t('Could not read the scale: type the weight.') } }));
        }
    }
    pos.addProduct(product);
}

// ---- approvals ----
function needApproval(request) {
    pinRequest.value = request;
    modals.value.pin = true;
}
function approved(data) {
    pos.current.approvals[pinRequest.value.kind] = data.token;
    window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message: `${t('Approved by')} ${data.approver.name}` } }));
}
function goPay() {
    if (pos.current.refund_of && !page.props.auth.can.includes('pos.refund') && page.props.auth.user.role !== 'owner' && !pos.current.approvals.refund) {
        return needApproval({ permission: 'pos.refund', kind: 'refund' });
    }
    if (pos.payChecks.some((check) => check(pos.current))) return;
    view.value = 'payment';
}
function switchedCashier(data) {
    pos.cashier = data.cashier;
    pos.cashierToken = data.token;
}

// ---- after payment ----
function paid(done) {
    receipt.value = buildReceipt(done, receiptContext());
    view.value = 'receipt';
}
function nextOrder() {
    receipt.value = null;
    view.value = 'order';
}
async function reprint(order) {
    await printReceipt(buildReceipt({ ...order, cashier: order.cashier }, receiptContext(true)), labels.value);
}
function refund(order) {
    modals.value.orders = false;
    pos.startRefund(order);
}

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    registerOffline(page.version);
    connectBridge(pos.settings.bridge_url, { token: pos.settings.bridge_token || null });
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    stopSounds();
});
</script>

<template>
    <Head :title="t('Cashier')" />
    <div class="flex h-screen flex-col overflow-hidden bg-bg text-ink">
        <!-- top bar -->
        <header class="on-wall relative z-20 flex min-h-16 shrink-0 flex-wrap items-center gap-2 bg-wall px-3 py-2 sm:flex-nowrap sm:py-0">
            <!-- Phones: the search and the modules' buttons go to a second row, so the menu is always in reach. -->
            <div v-if="session && view === 'order'" class="order-[9] h-0 basis-full sm:hidden" />
            <Link :href="route('dashboard')" class="flex items-center gap-2 rounded-control px-2 py-1.5 hover:bg-ink/5">
                <UiMark :size="34" />
                <span class="hidden font-bold md:block">{{ config.name }}</span>
            </Link>
            <span v-if="session" class="num hidden rounded-full bg-surface-2 px-2.5 py-1 text-xs text-muted sm:block">{{ session.name }}</span>

            <div v-if="session && view === 'order'" class="on-surface relative mx-1 order-[10] max-w-md flex-1 text-ink sm:order-none sm:mx-2">
                <UiIcon name="search" :size="16" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-muted" />
                <input ref="searchInput" v-model="search" type="search" class="ui-field h-11 border-transparent ps-9" :placeholder="`${t('Search or scan')} (F2)`" @keydown.enter="searchEnter" />
            </div>
            <div class="flex-1" :class="{ 'sm:hidden': session && view === 'order' }" />

            <!-- order tabs -->
            <div v-if="session && view === 'order'" class="hidden items-center gap-1 lg:flex">
                <button
                    v-for="(o, i) in orders"
                    :key="o.uid"
                    type="button"
                    class="num h-10 min-w-10 rounded-control px-2 text-sm font-bold"
                    :class="o.uid === currentUid ? 'bg-gold text-gold-fg' : o.refund_of ? 'bg-warning/15 text-warning' : 'bg-surface-2 hover:bg-ink/5'"
                    @click="pos.selectOrder(o.uid)"
                >{{ i + 1 }}</button>
                <button type="button" class="h-10 w-10 rounded-control bg-surface-2 hover:bg-ink/5" :title="t('New order')" @click="pos.newOrder()"><UiIcon name="plus" :size="16" class="mx-auto" /></button>
                <button v-if="pos.current?.lines.length || orders.length > 1" type="button" class="h-10 w-10 rounded-control hover:bg-danger/20 hover:text-danger" :title="t('Discard order')" @click="pos.discardOrder()"><UiIcon name="trash-2" :size="16" class="mx-auto" /></button>
            </div>

            <div v-if="session && view === 'order'" class="order-[11] flex items-center gap-1 sm:order-none sm:gap-2">
                <template v-for="ext in extensions" :key="ext.key"><component :is="ext.HeaderButton" v-if="ext.HeaderButton" /></template>
            </div>

            <!-- status -->
            <div class="flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium" :class="online ? 'bg-success/15 text-success' : 'bg-danger/20 text-danger'" :title="online ? t('Connected') : t('Offline: orders are kept on this device')">
                <span class="h-2 w-2 rounded-full" :class="online ? 'bg-success' : 'bg-danger'" />
                <span class="hidden sm:inline">{{ online ? t('Online') : t('Offline') }}</span>
                <span v-if="pendingCount" class="num">· {{ pendingCount }}</span>
            </div>
            <span v-if="rejectedCount" class="rounded-full bg-danger px-2 py-1 text-xs font-semibold text-white" :title="t('Orders the server refused')">{{ rejectedCount }}</span>

            <SoundButton />
            <button type="button" class="flex items-center gap-2 rounded-control px-2 py-1.5 hover:bg-ink/5" :title="t('Switch cashier')" @click="modals.cashierPin = true">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-surface-2 text-sm font-bold">{{ cashier?.name?.charAt(0) }}</span>
                <span class="hidden text-sm xl:block">{{ cashier?.name }}</span>
            </button>
            <div class="relative">
                <button type="button" class="rounded-control p-2 hover:bg-ink/5" @click="menuOpen = !menuOpen"><UiIcon name="menu" /></button>
                <div v-if="menuOpen" class="on-surface absolute end-0 top-12 z-30 w-60 animate-rise rounded-card border border-line bg-surface p-2 text-ink shadow-pop" @click="menuOpen = false">
                    <button v-if="session" type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="modals.orders = true"><UiIcon name="receipt" /> {{ t('Orders') }}</button>
                    <button v-if="session" type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="modals.cash = true"><UiIcon name="arrow-left-right" /> {{ t('Cash in / out') }}</button>
                    <button v-if="session && can('products.availability')" type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="modals.soldOut = true"><UiIcon name="ban" /> {{ t('Sold out items') }}</button>
                    <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="pos.sync()"><UiIcon name="refresh-cw" /> {{ t('Sync now') }}</button>
                    <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5" @click="toggleTheme"><UiIcon name="sun-moon" /> {{ t('Theme') }}</button>
                    <button v-if="session" type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-sm text-danger hover:bg-danger/10" @click="modals.close = true"><UiIcon name="lock" /> {{ t('Close session') }}</button>
                    <Link :href="route('dashboard')" class="flex w-full items-center gap-2 rounded-control px-3 py-2.5 text-sm font-medium hover:bg-ink/5"><UiIcon name="layout-dashboard" /> {{ t('Back office') }}</Link>
                </div>
            </div>
        </header>

        <!-- body -->
        <main class="relative min-h-0 flex-1">
            <OpenSessionPanel v-if="!session" />
            <PaymentPanel v-else-if="view === 'payment'" @back="view = 'order'" @done="paid" @need-approval="needApproval" />
            <ReceiptPanel v-else-if="view === 'receipt'" :receipt="receipt" :labels="labels" :auto-print="settings.receipt.auto_print" @next="nextOrder" />
            <!-- Phones and small tablets show one side at a time with a tab bar; from lg both sides. -->
            <div v-else class="flex h-full min-h-0 flex-col lg:grid lg:grid-cols-[1fr_24rem] xl:grid-cols-[1fr_28rem]">
                <div class="min-h-0 min-w-0 flex-1" :class="mobileTab === 'products' ? 'block' : 'hidden lg:block'">
                    <ProductGrid v-model:search="search" :products="pos.products" :categories="pos.categories" class="h-full" @add="addFromGrid" />
                </div>
                <div class="min-h-0 min-w-0 flex-1 lg:border-s lg:border-line" :class="mobileTab === 'cart' ? 'block' : 'hidden lg:block'">
                    <OrderPanel class="h-full" @pay="goPay" @need-approval="needApproval" @customer="modals.customer = true" />
                </div>
                <nav class="grid shrink-0 grid-cols-2 gap-2 border-t border-line bg-surface p-2 lg:hidden" data-test="mobile-tabs">
                    <button type="button" class="flex h-12 items-center justify-center gap-2 rounded-control text-sm font-bold" :class="mobileTab === 'products' ? 'bg-primary text-primary-fg' : 'bg-surface-2'" @click="mobileTab = 'products'">
                        <UiIcon name="layout-grid" :size="18" /> {{ t('Products') }}
                    </button>
                    <button type="button" class="flex h-12 items-center justify-center gap-2 rounded-control text-sm font-bold" :class="mobileTab === 'cart' ? 'bg-primary text-primary-fg' : 'bg-surface-2'" @click="mobileTab = 'cart'">
                        <UiIcon name="shopping-cart" :size="18" /> {{ t('Cart') }}
                        <span v-if="cartCount" class="num rounded-full px-2 py-0.5 text-xs" :class="mobileTab === 'cart' ? 'bg-primary-fg/20' : 'bg-primary/15 text-primary'">{{ cartCount }}</span>
                        <span class="num text-xs opacity-80">{{ money(pos.priced?.total ?? 0) }}</span>
                    </button>
                </nav>
            </div>
            <template v-for="ext in extensions" :key="ext.key"><component :is="ext.Layer" v-if="ext.Layer && session" :view="view" @need-approval="needApproval" /></template>
        </main>

        <CloseSessionModal v-model="modals.close" />
        <CashMoveModal v-model="modals.cash" />
        <SoldOutModal v-model="modals.soldOut" />
        <VariantModal :product="variantsOf.product" :variants="variantsOf.list" @pick="variantChosen" @close="variantChosen(null)" />
        <OrdersModal v-model="modals.orders" @reprint="reprint" @refund="refund" />
        <CustomerModal v-if="pos.customersEnabled" v-model="modals.customer" />
        <PinModal v-model="modals.pin" :permission="pinRequest.permission" @done="approved" />
        <PinModal v-model="modals.cashierPin" mode="cashier" @done="switchedCashier" />
        <UiToaster />
    </div>
</template>
