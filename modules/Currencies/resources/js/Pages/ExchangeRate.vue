<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiInput, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { convert, fromMajor, roundTo, toMajor } from '@/pos-app/engine/money';

const props = defineProps({ currency: String, currencies: Array, spec: Object, rate: String, history: Array, prices: Array, roundStep: Number, canManage: Boolean });
const { t } = useTrans();
const { money, foreignMoney, currency: local } = useMoney();
const when = (iso) => (iso ? new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '');
const num = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 6 });

const form = useForm({ currency: props.currency, rate: '', note: '' });
function saveRate() {
    form.post(route('admin.currencies.rates.store'), { preserveScroll: true, onSuccess: () => form.reset('rate', 'note') });
}
// What a typed rate would make of the dollar prices, before saving.
const preview = computed(() => {
    const rate = form.rate || props.rate;
    if (!rate || !/^\d+(\.\d+)?$/.test(String(rate))) return null;
    return (amount) => roundTo(convert(amount, props.spec.decimals, String(rate), local().decimals), props.roundStep);
});

// Dollar prices
const q = ref('');
const found = ref([]);
let timer;
watch(q, (v) => {
    clearTimeout(timer);
    if (!v) return (found.value = []);
    timer = setTimeout(async () => (found.value = (await axios.get(route('admin.currencies.products'), { params: { q: v } })).data), 250);
});
const editing = ref({});
function setPrice(productId, major) {
    const amount = major === '' || major === null ? null : fromMajor(String(major), props.spec.decimals);
    router.post(route('admin.currencies.prices.store'), { currency: props.currency, product_id: productId, amount }, {
        preserveScroll: true,
        onSuccess: () => {
            q.value = '';
            editing.value = {};
        },
    });
}
</script>

<template>
    <Head :title="t('Exchange rate')" />
    <AdminLayout :title="t('Exchange rate')">
        <UiPageHeader :title="t('Exchange rate')" :description="t('The day\'s dollar rate. Cashiers take dollars at this rate, and products priced in dollars follow it.')">
            <div v-if="currencies.length > 1" class="flex gap-1">
                <button v-for="c in currencies" :key="c" type="button" class="rounded-control px-3 py-2 text-sm font-medium" :class="c === currency ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" @click="router.get(route('admin.currencies.index'), { currency: c })">{{ c }}</button>
            </div>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 lg:grid-cols-[1fr_2fr]">
            <UiStatCard :label="t('1 :currency =', { currency })" :value="rate ? `${num(rate)} ${local().symbol}` : t('Not set')" icon="dollar-sign" :tone="rate ? 'primary' : 'warning'" :hint="history[0] ? when(history[0].at) : t('Set today\'s rate so the cashier can take dollars.')" />
            <UiCard v-if="canManage">
                <form class="grid gap-3 sm:grid-cols-[10rem_1fr_auto] sm:items-end" @submit.prevent="saveRate">
                    <UiInput v-model="form.rate" inputmode="decimal" dir="ltr" :label="t('New rate')" :placeholder="rate ?? '1310'" :error="form.errors.rate" required />
                    <UiInput v-model="form.note" :label="t('Note')" :placeholder="t('For example the market rate this morning')" />
                    <UiButton type="submit" icon="save" :loading="form.processing">{{ t('Save rate') }}</UiButton>
                </form>
                <p class="mt-2 text-sm text-muted">{{ t('Products priced in dollars get their new price at once, rounded to :step.', { step: money(roundStep) }) }}</p>
            </UiCard>
        </div>

        <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
            <UiCard :padded="false">
                <div class="flex flex-wrap items-center gap-3 border-b border-line p-4">
                    <h2 class="flex-1 font-semibold">{{ t('Products priced in dollars') }}</h2>
                    <div v-if="canManage" class="relative w-72">
                        <UiInput v-model="q" type="search" :placeholder="t('Add a product…')" />
                        <ul v-if="found.length" class="absolute inset-x-0 top-full z-10 mt-1 max-h-72 overflow-y-auto rounded-control border border-line bg-surface shadow-card">
                            <li v-for="p in found" :key="p.id">
                                <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-ink/5" @click="editing = { [p.id]: '' }; prices.some((x) => x.product_id === p.id) || prices.push({ product_id: p.id, name: p.name, sku: p.sku, amount: null, price: p.price }); q = ''">
                                    <span class="flex-1">{{ p.name }}</span><span class="num text-muted">{{ money(p.price) }}</span>
                                </button>
                            </li>
                        </ul>
                    </div>
                </div>
                <UiTable :rows="prices" :columns="[{ key: 'name', label: t('Product') }, { key: 'amount', label: currency, align: 'end' }, { key: 'price', label: t('Price now'), align: 'end' }, { key: 'next', label: t('At this rate'), align: 'end' }]">
                    <template #cell-amount="{ row }">
                        <form v-if="canManage && row.product_id in editing" class="flex justify-end gap-1" @submit.prevent="setPrice(row.product_id, editing[row.product_id])">
                            <input v-model="editing[row.product_id]" class="ui-field num w-24 py-1 text-end" dir="ltr" inputmode="decimal" autofocus />
                            <UiButton type="submit" size="sm" icon="check" />
                        </form>
                        <button v-else type="button" class="num font-semibold" :class="canManage ? 'hover:text-primary' : ''" dir="ltr" :disabled="!canManage" @click="editing = { [row.product_id]: row.amount ? toMajor(row.amount, spec.decimals) : '' }">{{ row.amount ? foreignMoney(row.amount, currency) : '—' }}</button>
                    </template>
                    <template #cell-price="{ row }"><span class="num">{{ money(row.price) }}</span></template>
                    <template #cell-next="{ row }"><span class="num text-muted">{{ preview && row.amount ? money(preview(row.amount)) : '—' }}</span></template>
                    <template #empty><UiEmptyState icon="dollar-sign" :title="t('No products priced in dollars')" :description="t('Add phones, devices or anything you price in dollars: its price in dinars follows the rate.')" /></template>
                </UiTable>
                <p v-if="canManage && prices.length" class="p-4 text-xs text-muted">{{ t('Clear the dollar price to go back to a fixed local price.') }}</p>
            </UiCard>

            <UiCard>
                <h2 class="mb-3 font-semibold">{{ t('Rate history') }}</h2>
                <ul v-if="history.length" class="divide-y divide-line text-sm">
                    <li v-for="(h, i) in history" :key="i" class="flex items-center gap-3 py-2">
                        <span class="num w-20 font-semibold">{{ num(h.rate) }}</span>
                        <span class="flex-1 truncate text-muted">{{ h.user }}<template v-if="h.note"> · {{ h.note }}</template></span>
                        <span class="num text-xs text-muted">{{ when(h.at) }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted">{{ t('No rate yet') }}</p>
            </UiCard>
        </div>
    </AdminLayout>
</template>
