<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/**
 * Phone orders. Type the caller's number: their name, addresses and last orders
 * come up. Pick dishes, pick an address, place: the order goes to the kitchen
 * and the cashier's delivery board at once.
 */
const props = defineProps({ products: Array, categories: Array, deliveryFee: Number, today: Array });
const { t } = useTrans();
const { money } = useMoney();
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

const phone = ref('');
const name = ref('');
const found = ref(null); // { customer, addresses, recent }
const looking = ref(false);
const addressId = ref(null);
const newAddress = ref({ label: '', area: '', address: '' });
const pickup = ref(false);
const withFee = ref(true);
const note = ref('');
const dueAt = ref('');
const cart = ref([]);
const search = ref('');
const category = ref(null);
const busy = ref(false);
const errors = ref({});
const todayList = ref(props.today);

let lookupTimer;
watch(phone, (v) => {
    clearTimeout(lookupTimer);
    if (v.replace(/\D/g, '').length < 7) return (found.value = null);
    lookupTimer = setTimeout(lookup, 350);
});
async function lookup() {
    looking.value = true;
    try {
        const { data } = await axios.get(route('delivery.call-center.lookup'), { params: { phone: phone.value } });
        found.value = data;
        if (data.customer) name.value = data.customer.name;
        addressId.value = data.addresses[0]?.id ?? null;
    } finally {
        looking.value = false;
    }
}

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.products.filter((p) => (q ? p.name.toLowerCase().includes(q) || p.name_alt?.toLowerCase().includes(q) || p.sku?.toLowerCase() === q : !category.value || p.category_id === category.value));
});
function add(p) {
    if (p.available === false) return toast('warning', t('This item is sold out.'));
    const line = cart.value.find((l) => l.product_id === p.id && !l.note);
    if (line) line.quantity++;
    else cart.value.push({ product_id: p.id, name: p.name, price: p.price, quantity: 1, note: '' });
}
function step(line, d) {
    line.quantity += d;
    if (line.quantity <= 0) cart.value = cart.value.filter((l) => l !== line);
}
function repeat(order) {
    cart.value = order.lines.filter((l) => !l.fee).map((l) => ({ product_id: l.product_id, name: l.name, price: props.products.find((p) => p.id === l.product_id)?.price ?? l.unit_price, quantity: Number(l.quantity), note: l.note ?? '' }));
}
const fee = computed(() => (!pickup.value && withFee.value ? props.deliveryFee : 0));
const total = computed(() => cart.value.reduce((s, l) => s + l.price * l.quantity, 0) + fee.value);
const ready = computed(() => phone.value && name.value && cart.value.length && (pickup.value || addressId.value || newAddress.value.address));

async function place() {
    busy.value = true;
    errors.value = {};
    try {
        const { data } = await axios.post(route('delivery.call-center.store'), {
            phone: phone.value, name: name.value, pickup: pickup.value,
            address_id: addressId.value, address: addressId.value ? null : newAddress.value,
            lines: cart.value.map((l) => ({ product_id: l.product_id, quantity: l.quantity, note: l.note || null })),
            note: note.value || null, due_at: dueAt.value ? new Date(dueAt.value).toISOString() : null, delivery_fee: withFee.value,
        });
        todayList.value = data.today;
        toast('success', `${t('Order placed')}: ${data.order.number}`);
        reset();
    } catch (e) {
        errors.value = e.response?.data?.errors ?? {};
        toast('error', e.response?.data?.message ?? t('No connection: try again.'));
    } finally {
        busy.value = false;
    }
}
function reset() {
    phone.value = '';
    name.value = '';
    found.value = null;
    addressId.value = null;
    newAddress.value = { label: '', area: '', address: '' };
    pickup.value = false;
    withFee.value = true;
    note.value = '';
    dueAt.value = '';
    cart.value = [];
}

const stateLabel = { new: 'New', accepted: 'In the kitchen', ready: 'Ready', out: 'On the way', delivered: 'Delivered', cancelled: 'Cancelled' };
const stateTone = { new: 'warning', accepted: 'info', ready: 'info', out: 'info', delivered: 'success', cancelled: 'neutral' };
let poll;
onMounted(() => (poll = setInterval(async () => {
    if (document.visibilityState !== 'visible') return;
    try {
        todayList.value = (await axios.get(route('delivery.call-center.today'))).data.today;
    } catch {
        // quiet
    }
}, 20000)));
onBeforeUnmount(() => clearInterval(poll));
const time = (iso) => new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
</script>

<template>
    <Head :title="t('Call center')" />
    <AdminLayout :title="t('Call center')">
        <div class="grid gap-4 lg:grid-cols-[20rem_minmax(0,1fr)] 2xl:grid-cols-[22rem_minmax(0,1fr)_22rem]">
            <!-- caller -->
            <UiCard>
                <h2 class="mb-3 flex items-center gap-2 font-semibold"><UiIcon name="phone" :size="18" /> {{ t('Caller') }}</h2>
                <div class="space-y-3">
                    <UiInput v-model="phone" type="tel" dir="ltr" inputmode="tel" :label="t('Phone')" placeholder="07xx xxx xxxx" :error="errors.phone?.[0]" autofocus />
                    <UiInput v-model="name" :label="t('Name')" :error="errors.name?.[0]" />
                    <p v-if="looking" class="text-sm text-muted">{{ t('Looking up…') }}</p>
                    <p v-else-if="found && !found.customer" class="text-sm text-muted">{{ t('New customer: they are saved with the order.') }}</p>
                    <p v-else-if="found?.customer?.balance" class="text-sm text-warning">{{ t('Owes') }} <span class="num">{{ money(found.customer.balance) }}</span></p>

                    <UiToggle v-model="pickup" :label="t('Pickup from the shop')" />
                    <template v-if="!pickup">
                        <div v-if="found?.addresses?.length" class="space-y-2">
                            <label v-for="a in found.addresses" :key="a.id" class="flex cursor-pointer items-start gap-2 rounded-control border p-2 text-sm" :class="addressId === a.id ? 'border-primary bg-primary/5' : 'border-line'">
                                <input v-model="addressId" type="radio" :value="a.id" class="mt-1" />
                                <span><span v-if="a.label" class="font-medium">{{ a.label }}: </span>{{ a.full }}</span>
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-control border p-2 text-sm" :class="addressId === null ? 'border-primary bg-primary/5' : 'border-line'">
                                <input v-model="addressId" type="radio" :value="null" /> {{ t('A new address') }}
                            </label>
                        </div>
                        <div v-if="addressId === null" class="space-y-2">
                            <div class="grid grid-cols-2 gap-2">
                                <UiInput v-model="newAddress.area" :label="t('Area')" :placeholder="t('Mansour')" />
                                <UiInput v-model="newAddress.label" :label="t('Label')" :placeholder="t('Home')" />
                            </div>
                            <UiInput v-model="newAddress.address" :label="t('Address')" :placeholder="t('Street, house, nearest landmark')" :error="errors.address?.[0]" />
                        </div>
                    </template>
                </div>

                <div v-if="found?.recent?.length" class="mt-4 border-t border-line pt-3">
                    <h3 class="mb-2 text-sm font-semibold">{{ t('Last orders') }}</h3>
                    <ul class="space-y-2 text-sm">
                        <li v-for="o in found.recent" :key="o.uuid" class="flex items-center gap-2">
                            <span class="min-w-0 flex-1 truncate">{{ o.number }} · {{ o.lines.filter((l) => !l.fee).map((l) => `${Number(l.quantity)}× ${l.name}`).join('، ') }}</span>
                            <UiButton size="sm" variant="ghost" icon="rotate-ccw" :title="t('Order again')" @click="repeat(o)" />
                        </li>
                    </ul>
                </div>
            </UiCard>

            <!-- menu -->
            <UiCard :padded="false" class="flex min-h-[32rem] min-w-0 flex-col">
                <div class="space-y-2 border-b border-line p-3">
                    <UiInput v-model="search" type="search" :placeholder="t('Search products')" />
                    <div v-if="!search" class="flex gap-2 overflow-x-auto pb-1">
                        <button type="button" class="shrink-0 rounded-full px-3 py-1.5 text-sm" :class="!category ? 'bg-primary text-primary-fg' : 'bg-surface-2'" @click="category = null">{{ t('All') }}</button>
                        <button v-for="c in categories" :key="c.id" type="button" class="shrink-0 rounded-full px-3 py-1.5 text-sm" :class="category === c.id ? 'bg-primary text-primary-fg' : 'bg-surface-2'" @click="category = c.id">{{ c.name }}</button>
                    </div>
                </div>
                <div class="grid flex-1 auto-rows-min grid-cols-[repeat(auto-fill,minmax(9rem,1fr))] gap-2 overflow-y-auto p-3">
                    <button v-for="p in shown" :key="p.id" type="button" class="relative flex min-h-20 flex-col justify-between rounded-card border border-line bg-surface p-3 text-start shadow-card hover:border-primary/60" :class="{ 'opacity-50': p.available === false }" @click="add(p)">
                        <span class="text-sm font-medium leading-tight">{{ p.name }}</span>
                        <span class="num mt-1 text-sm text-primary">{{ money(p.price) }}</span>
                        <span v-if="p.available === false" class="text-xs font-semibold text-danger">{{ t('Sold out') }}</span>
                    </button>
                </div>
            </UiCard>

            <!-- order -->
            <UiCard class="flex flex-col lg:col-span-2 2xl:col-span-1">
                <h2 class="mb-3 flex items-center gap-2 font-semibold"><UiIcon name="shopping-cart" :size="18" /> {{ t('Order summary') }}</h2>
                <UiEmptyState v-if="!cart.length" icon="utensils" :title="t('Nothing yet')" :description="t('Tap dishes on the menu.')" />
                <ul class="divide-y divide-line">
                    <li v-for="(l, i) in cart" :key="i" class="py-2">
                        <div class="flex items-center gap-2">
                            <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ l.name }}</span>
                            <button type="button" class="rounded-control border border-line p-1" :aria-label="t('Less')" @click="step(l, -1)"><UiIcon name="minus" :size="14" /></button>
                            <span class="num w-6 text-center font-semibold">{{ l.quantity }}</span>
                            <button type="button" class="rounded-control border border-line p-1" :aria-label="t('More')" @click="step(l, 1)"><UiIcon name="plus" :size="14" /></button>
                            <span class="num w-20 text-end text-sm">{{ money(l.price * l.quantity) }}</span>
                        </div>
                        <input v-model="l.note" class="mt-1 w-full border-0 bg-transparent p-0 text-xs text-muted focus:ring-0" :placeholder="t('Note for the kitchen')" />
                    </li>
                </ul>
                <div class="mt-auto space-y-3 border-t border-line pt-3">
                    <UiToggle v-if="!pickup && deliveryFee" v-model="withFee" :label="`${t('Delivery fee')} (${money(deliveryFee)})`" />
                    <UiInput v-model="note" :label="t('Note')" :placeholder="t('Ring the bell twice…')" />
                    <UiInput v-model="dueAt" type="datetime-local" :label="t('Wanted at (optional)')" dir="ltr" />
                    <div class="flex items-center justify-between text-lg font-semibold"><span>{{ t('Total') }}</span><span class="num">{{ money(total) }}</span></div>
                    <UiButton class="w-full" size="lg" icon="send" :disabled="!ready" :loading="busy" @click="place">{{ t('Place the order') }}</UiButton>
                </div>
            </UiCard>
        </div>

        <UiCard :padded="false" class="mt-4">
            <h2 class="border-b border-line p-4 font-semibold">{{ t('Phone orders today') }}</h2>
            <UiEmptyState v-if="!todayList.length" icon="headset" :title="t('No phone orders yet today')" />
            <ul class="divide-y divide-line">
                <li v-for="o in todayList" :key="o.uuid" class="flex flex-wrap items-center gap-3 px-4 py-2 text-sm">
                    <span class="num w-14 text-muted">{{ time(o.placed_at) }}</span>
                    <span class="font-medium">{{ o.number }}</span>
                    <span>{{ o.customer_name }}</span>
                    <span class="num text-muted" dir="ltr">{{ o.customer_phone }}</span>
                    <span class="min-w-0 flex-1 truncate text-muted">{{ o.address ?? t('Pickup') }}</span>
                    <span v-if="o.courier" class="text-muted"><UiIcon name="bike" :size="12" class="inline" /> {{ o.courier }}</span>
                    <UiBadge :tone="stateTone[o.state]">{{ t(stateLabel[o.state]) }}</UiBadge>
                    <span class="num font-medium">{{ money(o.total) }}</span>
                </li>
            </ul>
        </UiCard>
    </AdminLayout>
</template>
