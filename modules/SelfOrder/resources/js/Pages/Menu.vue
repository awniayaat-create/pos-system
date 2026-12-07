<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { UiButton, UiIcon, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/**
 * The customer's menu: from a table's QR code on their phone, or on a kiosk.
 * The order goes to the cashier and the kitchen; payment is at the counter.
 */
const props = defineProps({ point: Object, company: Object, categories: Array, products: Array, afterText: String });
const { t } = useTrans();
const { money } = useMoney();
const kiosk = props.point.kind === 'kiosk';

const storageKey = `self-order.${props.point.token}`;
const saved = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null');
const cart = ref(saved?.cart ?? []); // [{ product_id, name, price, quantity, note }]
const placed = ref(saved?.placed ?? null); // { order, status_url }
const category = ref(null);
const cartOpen = ref(false);
const name = ref('');
const takeaway = ref(null); // kiosk asks first: true / false
const busy = ref(false);
const error = ref('');
watch([cart, placed], () => sessionStorage.setItem(storageKey, JSON.stringify({ cart: cart.value, placed: placed.value })), { deep: true });

// Products with variants (sizes) show once; the size is picked after.
const shown = computed(() => props.products.filter((p) => !p.parent_id && (category.value === null || p.category_id === category.value)));
const variantsOf = (p) => props.products.filter((v) => v.parent_id === p.id);
const colorOf = (p) => p.color ?? props.categories.find((c) => c.id === p.category_id)?.color ?? '#64748b';
const usedCategories = computed(() => props.categories.filter((c) => props.products.some((p) => p.category_id === c.id)));
const count = computed(() => cart.value.reduce((s, l) => s + l.quantity, 0));
const total = computed(() => cart.value.reduce((s, l) => s + (l.price ?? 0) * l.quantity, 0));
const hasPrices = computed(() => props.products.some((p) => p.price !== null));

const picking = ref(null);
function tap(p) {
    if (p.available === false) return;
    const variants = variantsOf(p);
    if (variants.length) return (picking.value = { product: p, variants });
    add(p);
}
function add(p, label = null) {
    picking.value = null;
    const line = cart.value.find((l) => l.product_id === p.id && !l.note);
    if (line) line.quantity = Math.min(50, line.quantity + 1);
    else cart.value.push({ product_id: p.id, name: label ?? p.name, price: p.price, quantity: 1, note: '' });
}
const qtyOf = (p) => cart.value.filter((l) => l.product_id === p.id || variantsOf(p).some((v) => v.id === l.product_id)).reduce((s, l) => s + l.quantity, 0);
function change(line, by) {
    line.quantity += by;
    if (line.quantity <= 0) cart.value = cart.value.filter((l) => l !== line);
}

async function send() {
    if (!cart.value.length || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('self-order.orders.store', props.point.token), {
            lines: cart.value.map((l) => ({ product_id: l.product_id, quantity: l.quantity, note: l.note || null })),
            name: name.value || null,
            takeaway: !!takeaway.value,
        });
        placed.value = data;
        cart.value = [];
        cartOpen.value = false;
        startPolling();
        if (kiosk) setTimeout(resetKiosk, 25000);
    } catch (e) {
        error.value = e.response?.data?.message ?? t('No connection: try again.');
    } finally {
        busy.value = false;
    }
}

// Status: received → being prepared → ready.
let poller = null;
function startPolling() {
    clearInterval(poller);
    if (!placed.value || kiosk) return;
    poller = setInterval(async () => {
        try {
            const { data } = await axios.get(placed.value.status_url);
            placed.value = { ...placed.value, order: data.order };
            if (['delivered', 'cancelled'].includes(data.order.state) || data.order.paid) clearInterval(poller);
        } catch {
            // keep trying
        }
    }, 8000);
}
startPolling();
onBeforeUnmount(() => clearInterval(poller));
const stateLabel = computed(() => ({
    new: t('Received: waiting for the cashier'),
    accepted: t('Being prepared'),
    ready: t('Ready'),
    out: t('On the way'),
    delivered: t('Served'),
    cancelled: t('Cancelled: please ask the staff'),
})[placed.value?.order.state] ?? '');
function orderMore() {
    placed.value = null;
    clearInterval(poller);
}
function resetKiosk() {
    placed.value = null;
    cart.value = [];
    takeaway.value = null;
    name.value = '';
    category.value = null;
}
</script>

<template>
    <Head :title="company.name" />
    <div class="min-h-screen bg-bg text-ink" :class="kiosk ? 'text-lg' : ''">
        <header class="sticky top-0 z-20 flex items-center justify-between gap-3 bg-primary px-4 py-3 text-primary-fg shadow">
            <div class="flex min-w-0 items-center gap-2 font-bold"><UiIcon name="store" /> <span class="truncate">{{ company.name }}</span></div>
            <span class="shrink-0 rounded-full bg-primary-fg/15 px-3 py-1 text-sm">{{ point.name }}</span>
        </header>

        <!-- kiosk: eat here or take away -->
        <div v-if="kiosk && takeaway === null && !placed" class="flex min-h-[80vh] flex-col items-center justify-center gap-6 p-6">
            <p class="text-3xl font-bold">{{ t('Welcome') }}</p>
            <div class="grid w-full max-w-2xl gap-4 sm:grid-cols-2">
                <button type="button" class="flex h-48 flex-col items-center justify-center gap-3 rounded-card border-2 border-line bg-surface text-2xl font-semibold shadow-card hover:border-primary" @click="takeaway = false"><UiIcon name="utensils" :size="48" class="text-primary" /> {{ t('Eat here') }}</button>
                <button type="button" class="flex h-48 flex-col items-center justify-center gap-3 rounded-card border-2 border-line bg-surface text-2xl font-semibold shadow-card hover:border-primary" @click="takeaway = true"><UiIcon name="shopping-bag" :size="48" class="text-primary" /> {{ t('Take away') }}</button>
            </div>
        </div>

        <!-- after ordering -->
        <div v-else-if="placed" class="mx-auto flex max-w-md flex-col items-center gap-4 p-6 text-center">
            <span class="mt-6 flex h-20 w-20 items-center justify-center rounded-full bg-success/15 text-success"><UiIcon name="check" :size="44" /></span>
            <p class="text-xl font-semibold">{{ t('Your order was sent') }}</p>
            <p class="text-sm text-muted">{{ t('Order number') }}</p>
            <p class="num text-6xl font-bold text-primary">{{ placed.order.number }}</p>
            <p v-if="!kiosk" class="rounded-full bg-primary/10 px-4 py-2 font-medium text-primary">{{ stateLabel }}</p>
            <div class="w-full rounded-card border border-line bg-surface p-4 text-start text-sm">
                <div v-for="(l, i) in placed.order.lines" :key="i" class="flex justify-between py-1"><span>{{ l.name }}</span><span class="num">× {{ l.quantity }}</span></div>
                <div v-if="hasPrices" class="mt-2 flex justify-between border-t border-line pt-2 font-semibold"><span>{{ t('Total') }}</span><span class="num">{{ money(placed.order.total) }}</span></div>
            </div>
            <p class="text-muted">{{ afterText }}</p>
            <UiButton v-if="!kiosk" variant="secondary" icon="plus" @click="orderMore">{{ t('Order more') }}</UiButton>
            <UiButton v-else icon="check" @click="resetKiosk">{{ t('Done') }}</UiButton>
        </div>

        <!-- menu -->
        <template v-else>
            <nav class="sticky top-[52px] z-10 flex gap-2 overflow-x-auto bg-bg/95 px-4 py-3 backdrop-blur">
                <button type="button" class="shrink-0 rounded-full px-4 py-2 text-sm font-medium" :class="category === null ? 'bg-primary text-primary-fg' : 'bg-surface'" @click="category = null">{{ t('All') }}</button>
                <button v-for="c in usedCategories" :key="c.id" type="button" class="shrink-0 rounded-full px-4 py-2 text-sm font-medium" :class="category === c.id ? 'bg-primary text-primary-fg' : 'bg-surface'" @click="category = c.id">{{ c.name }}</button>
            </nav>
            <div class="grid grid-cols-2 gap-3 px-4 pb-28 sm:grid-cols-3" :class="kiosk ? 'lg:grid-cols-4' : 'lg:grid-cols-5'">
                <button
                    v-for="p in shown"
                    :key="p.id"
                    type="button"
                    class="relative flex flex-col overflow-hidden rounded-card border border-line bg-surface text-start shadow-card active:scale-[0.98]"
                    :class="{ 'opacity-50': p.available === false }"
                    @click="tap(p)"
                >
                    <div class="flex aspect-[4/3] items-center justify-center" :style="{ background: colorOf(p) + '22' }">
                        <img v-if="p.image" :src="p.image" :alt="p.name" class="h-full w-full object-cover" loading="lazy" />
                        <span v-else class="text-4xl font-bold" :style="{ color: colorOf(p) }">{{ p.name.charAt(0) }}</span>
                    </div>
                    <div class="p-3">
                        <p class="font-semibold leading-snug">{{ p.name }}</p>
                        <p v-if="p.available === false" class="text-sm text-danger">{{ t('Sold out') }}</p>
                        <p v-else-if="p.price !== null" class="num text-sm text-primary">{{ money(p.price) }}</p>
                    </div>
                    <span v-if="qtyOf(p)" class="num absolute end-2 top-2 flex h-8 min-w-8 items-center justify-center rounded-full bg-primary px-2 text-sm font-bold text-primary-fg">{{ qtyOf(p) }}</span>
                </button>
            </div>

            <!-- cart bar -->
            <div v-if="count" class="fixed inset-x-0 bottom-0 z-20 p-3">
                <button type="button" class="mx-auto flex h-14 w-full max-w-xl items-center justify-between rounded-control bg-success px-5 font-bold text-white shadow-pop" @click="cartOpen = true">
                    <span class="flex items-center gap-2"><UiIcon name="shopping-cart" /> {{ t('My order') }} <span class="num rounded-full bg-white/20 px-2 text-sm">{{ count }}</span></span>
                    <span v-if="hasPrices" class="num">{{ money(total) }}</span>
                </button>
            </div>
        </template>

        <UiModal v-model="cartOpen" :title="t('My order')">
            <div class="space-y-3">
                <div v-for="(line, i) in cart" :key="i" class="rounded-control border border-line p-3">
                    <div class="flex items-center gap-3">
                        <p class="flex-1 font-medium">{{ line.name }}</p>
                        <button type="button" class="h-9 w-9 rounded-control border border-line text-lg" @click="change(line, -1)">−</button>
                        <span class="num w-6 text-center font-semibold">{{ line.quantity }}</span>
                        <button type="button" class="h-9 w-9 rounded-control border border-line text-lg" @click="change(line, 1)">+</button>
                    </div>
                    <input v-model="line.note" class="ui-field mt-2 h-9 text-sm" maxlength="120" :placeholder="t('Note (no onion, extra sauce…)')" />
                </div>
                <input v-if="kiosk || point.kind === 'counter'" v-model="name" class="ui-field" maxlength="60" :placeholder="t('Your name (we call it when ready)')" />
                <p v-if="error" class="text-sm text-danger">{{ error }}</p>
            </div>
            <template #footer>
                <span v-if="hasPrices" class="num me-auto font-semibold">{{ money(total) }}</span>
                <UiButton variant="secondary" @click="cartOpen = false">{{ t('Add more') }}</UiButton>
                <UiButton icon="send" :loading="busy" :disabled="!cart.length" @click="send">{{ t('Send order') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!picking" :title="picking?.product.name ?? ''" @update:model-value="picking = null">
            <div v-if="picking" class="grid grid-cols-2 gap-2">
                <button v-for="v in picking.variants" :key="v.id" type="button" class="min-h-touch rounded-control border border-line px-3 py-2 text-start hover:border-primary disabled:opacity-50" :disabled="v.available === false" @click="add(v, v.name)">
                    {{ v.variant ?? v.name }}
                    <span v-if="v.price !== null" class="num block text-sm text-primary">{{ money(v.price) }}</span>
                </button>
            </div>
        </UiModal>
    </div>
</template>
