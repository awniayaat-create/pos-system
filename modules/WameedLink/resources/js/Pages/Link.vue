<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiPageHeader, UiSelect, UiStatCard, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** This shop on Wameed: the code to paste, what it sells there, and whether everything goes through. */
const props = defineProps({ linked: Boolean, host: String, state: Object, options: Object, categories: Array, methods: Array, waiting: Number, problems: Array });
const { t } = useTrans();
const when = (iso) => (iso ? new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : t('Never'));

const code = useForm({ code: '' });
const connect = () => code.post(route('admin.wameed-link.connect'), { preserveScroll: true, onSuccess: () => (code.reset()) });
const disconnect = () => confirm(t('Stop selling on Wameed from this Nuqta? The store keeps its menu there.')) && router.delete(route('admin.wameed-link.disconnect'));

const all = ref(props.options.categories === null);
const form = useForm({ categories: props.options.categories ?? [], stock: props.options.stock, payment_method_id: props.options.payment_method_id });
const save = () => form.transform((d) => ({ ...d, categories: all.value ? null : d.categories })).put(route('admin.wameed-link.update'), { preserveScroll: true, onSuccess: run });
const pick = (id) => (form.categories = form.categories.includes(id) ? form.categories.filter((c) => c !== id) : [...form.categories, id]);

const running = ref(false);
const failed = ref('');
async function run() {
    running.value = true;
    failed.value = '';
    try {
        failed.value = (await axios.post(route('admin.wameed-link.run'))).data.error ?? '';
    } catch (e) {
        failed.value = e.response?.data?.message ?? e.message;
    } finally {
        running.value = false;
        router.reload({ only: ['state', 'options', 'waiting', 'problems'] });
    }
}
const error = computed(() => failed.value || props.state.error);
const why = computed(() => ({ weighed: t('Sold by weight'), no_price: t('It has no price'), tax_on_top: t('Its tax is added on top of the price'), sizes: t('Too many sizes, or two with one name'), too_many: t('The menu is full.') }));
</script>

<template>
    <Head :title="t('Sell on Wameed')" />
    <AdminLayout :title="t('Sell on Wameed')">
        <UiPageHeader :title="t('Sell on Wameed')" :description="t('Enter your products once, here. They show in the Wameed app, and its orders reach your cashier by themselves.')">
            <UiButton v-if="linked" icon="refresh-cw" :loading="running" data-test="run" @click="run">{{ t('Sync now') }}</UiButton>
        </UiPageHeader>

        <UiCard v-if="!linked" class="max-w-2xl">
            <form class="space-y-4" @submit.prevent="connect">
                <h2 class="font-semibold">{{ t('Paste the link code') }}</h2>
                <p class="text-sm text-muted">{{ t('Wameed\'s management gives you this code when your store joins. It starts with WMD1.') }}</p>
                <textarea v-model="code.code" rows="4" dir="ltr" class="ui-field h-auto font-mono text-xs" placeholder="WMD1.…" :aria-label="t('Paste the link code')" data-test="code" />
                <p v-if="code.errors.code" class="text-sm text-danger">{{ code.errors.code }}</p>
                <div class="flex justify-end"><UiButton type="submit" icon="key-round" :loading="code.processing">{{ t('Link to Wameed') }}</UiButton></div>
            </form>
        </UiCard>

        <template v-else>
            <div class="ui-stats mb-6 sm:grid-cols-3">
                <UiStatCard :label="t('Shown in the app')" :value="String(state.hello?.items ?? 0)" icon="store" tone="success" />
                <UiStatCard :label="t('Waiting for Wameed\'s approval')" :value="String(state.hello?.waiting ?? 0)" icon="clock" :tone="state.hello?.waiting ? 'warning' : 'info'" />
                <UiStatCard :label="t('Orders last checked')" :value="when(state.orders_at)" icon="refresh-cw" tone="info" />
            </div>

            <div v-if="!options.picked" class="mb-6 rounded-card border border-warning/40 bg-surface p-4 text-sm font-medium" data-test="pick-first">{{ t('One step left: pick what you sell there and save. Nothing is sent before that.') }}</div>
            <div v-if="error" class="mb-6 rounded-card border border-danger/40 bg-surface p-4 text-sm font-medium text-danger" data-test="error">{{ error }}</div>
            <div v-if="waiting" class="mb-6 rounded-card border border-line bg-surface p-4 text-sm">{{ t(':n orders moved on here and Wameed has not heard yet: they are sent when the connection is back.', { n: waiting }) }}</div>
            <UiCard v-if="problems.length" class="mb-6">
                <h2 class="mb-2 font-semibold">{{ t('Orders that need a look') }}</h2>
                <ul class="divide-y divide-line text-sm"><li v-for="p in problems" :key="p.id" class="flex gap-3 py-2"><span class="num font-medium" dir="ltr">{{ p.number }}</span><span class="text-danger">{{ p.error }}</span></li></ul>
            </UiCard>

            <div class="grid items-start gap-6 lg:grid-cols-[3fr_2fr]">
                <UiCard>
                    <form class="space-y-5" @submit.prevent="save">
                        <h2 class="font-semibold">{{ t('What you sell there') }}</h2>
                        <UiToggle v-model="all" :label="t('Everything the cashier sells')" />
                        <div v-if="!all">
                            <div class="flex flex-wrap gap-2">
                                <button v-for="c in categories" :key="c.id" type="button" class="rounded-full border px-3 py-1.5 text-sm" :class="form.categories.includes(c.id) ? 'border-primary bg-primary text-primary-fg' : 'border-line'" :aria-pressed="form.categories.includes(c.id)" @click="pick(c.id)">{{ c.name }}</button>
                            </div>
                            <p v-if="form.errors.categories || !form.categories.length" class="mt-2 text-sm text-danger">{{ t('Pick at least one category.') }}</p>
                        </div>
                        <div>
                            <UiToggle v-model="form.stock" :label="t('Sold out when the stock reaches zero')" />
                            <p class="mt-1 text-sm text-muted">{{ t('Only for products that keep stock. Leave it off if you do not count your stock.') }}</p>
                        </div>
                        <div>
                            <UiSelect v-model="form.payment_method_id" :label="t('Record orders the driver collects as')" :options="methods" :placeholder="t('Pick a payment method')" :error="form.errors.payment_method_id" />
                            <p class="mt-1 text-sm text-muted">{{ t('Wameed takes this money from the customer and pays you. It does not go in your drawer.') }}</p>
                        </div>
                        <div class="flex justify-end"><UiButton type="submit" icon="save" :loading="form.processing" :disabled="!all && !form.categories.length">{{ t('Save') }}</UiButton></div>
                    </form>
                </UiCard>

                <div class="space-y-6">
                    <UiCard>
                        <div class="flex items-center gap-2"><h2 class="flex-1 font-semibold">{{ state.hello?.store?.name }}</h2><UiBadge :tone="state.hello?.store?.active ? 'success' : 'warning'">{{ state.hello?.store?.active ? t('Shown in the app') : t('Not open yet') }}</UiBadge></div>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-muted">{{ t('Commission') }}</dt><dd class="num">{{ state.hello?.store?.commission }}%</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-muted">{{ t('Menu last sent') }}</dt><dd class="num">{{ when(state.menu_at) }}</dd></div>
                            <div v-if="state.photos" class="flex justify-between gap-3"><dt class="text-muted">{{ t('Photos on their way') }}</dt><dd class="num">{{ state.photos }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-muted">{{ t('Server') }}</dt><dd class="num" dir="ltr">{{ host }}</dd></div>
                        </dl>
                        <p class="mt-3 text-sm text-muted">{{ t('Wameed sees only its own orders and this menu. Your other sales, costs and customers stay here.') }}</p>
                        <button type="button" class="mt-4 text-sm font-medium text-danger" @click="disconnect">{{ t('Stop the link') }}</button>
                    </UiCard>
                    <UiCard v-if="state.hello?.rejected?.length">
                        <h2 class="mb-2 font-semibold">{{ t('Sent back by Wameed') }}</h2>
                        <ul class="divide-y divide-line text-sm"><li v-for="(r, i) in state.hello.rejected" :key="i" class="py-2"><p class="font-medium">{{ r.name }}</p><p class="text-muted">{{ r.reason }}</p></li></ul>
                    </UiCard>
                    <UiCard v-if="state.left_out.length">
                        <h2 class="mb-2 font-semibold">{{ t('Products not sent') }} <span class="num text-sm font-normal text-muted">{{ state.left_out_count }}</span></h2>
                        <ul class="max-h-60 divide-y divide-line overflow-y-auto text-sm"><li v-for="(r, i) in state.left_out" :key="i" class="flex justify-between gap-3 py-2"><span>{{ r.name }}</span><span class="text-muted">{{ why[r.why] }}</span></li></ul>
                    </UiCard>
                </div>
            </div>
        </template>
    </AdminLayout>
</template>
