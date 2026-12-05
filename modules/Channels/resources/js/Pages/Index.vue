<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ channels: Array, recent: Array, days: Number, filter: [String, Number, null], paymentMethods: Array, apiBase: String });
const { t } = useTrans();
const { money } = useMoney();
const when = (iso) => (iso ? new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'short', timeStyle: 'short' }) : '');

const totals = computed(() => props.channels.reduce((s, c) => ({ orders: s.orders + c.orders, sales: s.sales + c.sales, commission: s.commission + c.commission }), { orders: 0, sales: 0, commission: 0 }));
const stateLabel = { new: 'New', accepted: 'In the kitchen', ready: 'Ready', out: 'On the way', delivered: 'Delivered', cancelled: 'Cancelled' };
const stateTone = { new: 'warning', accepted: 'info', ready: 'info', out: 'info', delivered: 'success', cancelled: 'neutral' };
const kinds = computed(() => ({ app: t('Delivery app'), phone: t('Phone'), web: t('Website') }));

const editing = ref(null);
const form = useForm({ code: '', name: '', kind: 'app', color: '#f97316', commission_percent: '0', payment_method_id: null, webhook_url: '', auto_accept: false, is_active: true, max_orders: null });
function edit(channel = null) {
    editing.value = channel ?? {};
    form.clearErrors();
    form.defaults(channel ? { ...channel, commission_percent: String(channel.commission_percent), webhook_url: channel.webhook_url ?? '', max_orders: channel.max_orders ?? '' } : { code: '', name: '', kind: 'app', color: '#f97316', commission_percent: '0', payment_method_id: null, webhook_url: '', auto_accept: false, is_active: true, max_orders: '' });
    form.reset();
}
function save() {
    const done = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    if (editing.value?.id) form.transform(({ code, ...rest }) => rest).put(route('admin.channels.update', editing.value.id), done);
    else form.transform((d) => d).post(route('admin.channels.store'), done);
}

const issued = ref(null);
async function newKey(channel) {
    const { data } = await axios.post(route('admin.channels.key', channel.id));
    issued.value = { channel, token: data.token };
    router.reload({ only: ['channels'] });
}
const copy = (text) => navigator.clipboard?.writeText(text);
</script>

<template>
    <Head :title="t('Order channels')" />
    <AdminLayout :title="t('Order channels')">
        <UiPageHeader :title="t('Order channels')" :description="t('Delivery apps, the phone and your website. Their orders reach the cashier\'s delivery board and the kitchen, and sold out items are taken off every channel.')">
            <div class="flex gap-1">
                <button v-for="d in [1, 7, 30]" :key="d" type="button" class="rounded-control px-3 py-2 text-sm font-medium" :class="d === days ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" @click="router.get(route('admin.channels.index'), { days: d }, { preserveState: true })">{{ d === 1 ? t('Today') : t(':n days', { n: d }) }}</button>
            </div>
            <UiButton icon="plus" @click="edit()">{{ t('New channel') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Orders')" :value="String(totals.orders)" icon="receipt" />
            <UiStatCard :label="t('Sales')" :value="money(totals.sales)" icon="chart-line" tone="success" />
            <UiStatCard :label="t('App commissions')" :value="money(totals.commission)" icon="percent" tone="warning" />
        </div>

        <div class="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <UiCard v-for="c in channels" :key="c.id" :class="{ 'opacity-60': !c.is_active }">
                <div class="flex items-start gap-3">
                    <span class="mt-1 h-3 w-3 shrink-0 rounded-full" :style="{ background: c.color ?? 'rgb(var(--color-primary))' }" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">{{ c.name }} <UiBadge tone="neutral">{{ kinds[c.kind] }}</UiBadge> <UiBadge v-if="!c.is_active" tone="neutral">{{ t('Switched off') }}</UiBadge> <UiBadge v-if="c.paused" tone="warning">{{ t('Paused') }}</UiBadge></p>
                        <p class="num text-xs text-muted" dir="ltr">{{ c.code }}</p>
                    </div>
                    <UiButton size="sm" variant="ghost" icon="pencil" :title="t('Edit')" @click="edit(c)" />
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-muted">{{ t('Orders') }}</dt><dd class="num font-semibold">{{ c.orders }}<span v-if="c.cancelled" class="text-xs font-normal text-danger"> −{{ c.cancelled }}</span></dd></div>
                    <div><dt class="text-muted">{{ t('Sales') }}</dt><dd class="num font-semibold">{{ money(c.sales) }}</dd></div>
                    <div><dt class="text-muted">{{ t('Commission') }} {{ c.commission_percent }}%</dt><dd class="num font-semibold">{{ money(c.commission) }}</dd></div>
                </dl>
                <div v-if="c.kind !== 'phone'" class="mt-3 flex items-center gap-2 border-t border-line pt-3 text-sm">
                    <UiIcon name="key-round" :size="14" class="text-muted" />
                    <span class="flex-1 text-muted">{{ c.has_key ? t('The app has a key') : t('No key yet') }}</span>
                    <UiButton size="sm" variant="secondary" @click="newKey(c)">{{ c.has_key ? t('New key') : t('Issue a key') }}</UiButton>
                </div>
            </UiCard>
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-3 border-b border-line p-4">
                <h2 class="flex-1 font-semibold">{{ t('Latest orders') }}</h2>
                <UiSelect :model-value="filter ? Number(filter) : null" :options="channels.map((c) => ({ value: c.id, label: c.name }))" :placeholder="t('All channels')" class="w-48" @update:model-value="(v) => router.get(route('admin.channels.index'), { days, channel: v || undefined }, { preserveState: true })" />
            </div>
            <UiTable
                :rows="recent"
                :columns="[
                    { key: 'number', label: t('Order number') },
                    { key: 'customer', label: t('Customer') },
                    { key: 'state', label: t('State') },
                    { key: 'placed_at', label: t('Placed') },
                    { key: 'total', label: t('Total'), align: 'end' },
                ]"
            >
                <template #cell-number="{ row }"><span class="font-medium">{{ row.number }}</span> <span class="text-sm text-muted">{{ row.channel_name }}</span> <span v-if="row.external_id" class="num text-xs text-muted" dir="ltr">#{{ row.external_id }}</span></template>
                <template #cell-customer="{ row }"><span>{{ row.customer_name ?? '—' }}</span> <span class="num text-xs text-muted">{{ row.customer_phone }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="stateTone[row.state]">{{ t(stateLabel[row.state]) }}</UiBadge> <UiBadge v-if="row.paid" tone="success">{{ t('Paid') }}</UiBadge><p v-if="row.cancel_reason" class="text-xs text-muted">{{ row.cancel_reason }}</p></template>
                <template #cell-placed_at="{ row }"><span class="num text-sm text-muted">{{ when(row.placed_at) }}</span></template>
                <template #cell-total="{ row }"><span class="num font-medium">{{ money(row.total) }}</span></template>
                <template #empty><UiEmptyState icon="bike" :title="t('No delivery orders yet')" :description="t('Orders from the apps and the call center show here.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal :model-value="!!editing" :title="editing?.id ? editing.name : t('New channel')" @update:model-value="editing = null">
            <form id="channel-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <UiInput v-if="!editing?.id" v-model="form.code" dir="ltr" :label="t('Code')" placeholder="talabat" :error="form.errors.code" required />
                <UiInput v-model="form.name" :label="t('Name')" :error="form.errors.name" required />
                <UiSelect v-model="form.kind" :label="t('Kind')" :options="kinds" />
                <UiInput v-model="form.color" type="color" :label="t('Colour')" />
                <UiInput v-model="form.commission_percent" inputmode="decimal" dir="ltr" :label="t('Commission %')" :error="form.errors.commission_percent" />
                <UiSelect v-model="form.payment_method_id" :label="t('Paid on the app with')" :options="paymentMethods.map((m) => ({ value: m.id, label: m.name }))" :placeholder="t('Cash on delivery')" />
                <UiInput v-model="form.max_orders" inputmode="numeric" dir="ltr" class="sm:col-span-2" :label="t('Most orders per time slot (empty = no limit)')" :error="form.errors.max_orders" />
                <UiInput v-model="form.webhook_url" class="sm:col-span-2" dir="ltr" type="url" :label="t('Webhook URL (optional)')" placeholder="https://" :error="form.errors.webhook_url" />
                <UiToggle v-model="form.auto_accept" class="sm:col-span-2" :label="t('Accept orders automatically')" :description="t('They go straight to the kitchen.')" />
                <UiToggle v-model="form.is_active" class="sm:col-span-2" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton variant="ghost" @click="editing = null">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="channel-form" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!issued" :title="t('The app\'s key')" @update:model-value="issued = null">
            <p class="mb-3 text-sm text-muted">{{ t('Give this key to :name. It is shown only once; a new key stops the old one.', { name: issued?.channel.name }) }}</p>
            <div class="flex items-center gap-2 rounded-control bg-surface-2 p-3">
                <code class="num flex-1 break-all text-sm" dir="ltr">{{ issued?.token }}</code>
                <UiButton size="sm" variant="ghost" icon="copy" :title="t('Copy')" @click="copy(issued?.token)" />
            </div>
            <dl class="mt-4 space-y-1 text-sm" dir="ltr">
                <div><dt class="inline text-muted">Menu: </dt><dd class="num inline">GET {{ apiBase }}/{{ issued?.channel.code }}/menu</dd></div>
                <div><dt class="inline text-muted">Orders: </dt><dd class="num inline">POST {{ apiBase }}/{{ issued?.channel.code }}/orders</dd></div>
                <div><dt class="inline text-muted">Auth: </dt><dd class="num inline">Authorization: Bearer &lt;key&gt;</dd></div>
            </dl>
        </UiModal>
    </AdminLayout>
</template>
