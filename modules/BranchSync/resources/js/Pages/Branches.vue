<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ branches: Array, totals: Object, canManage: Boolean, hqUrl: String });
const { t } = useTrans();
const { money } = useMoney();
const when = (iso) => (iso ? new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : t('Never'));
const qty = (q) => Number(q).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 3 });

// New branch: the token is shown once.
const adding = ref(false);
const form = ref({ code: '', name: '' });
const errors = ref({});
const saving = ref(false);
const issued = ref(null);
async function add() {
    saving.value = true;
    errors.value = {};
    try {
        const { data } = await axios.post(route('admin.branches.store'), form.value);
        adding.value = false;
        issued.value = { name: form.value.name, token: data.token };
        form.value = { code: '', name: '' };
        router.reload({ only: ['branches', 'totals'] });
    } catch (e) {
        errors.value = Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, v]) => [k, v[0]]));
    } finally {
        saving.value = false;
    }
}

// One branch
const branch = ref(null);
const detail = ref(null);
const stockQuery = ref('');
const edit = useForm({ name: '', is_active: true });
async function load() {
    detail.value = (await axios.get(route('admin.branches.show', branch.value.id), { params: { q: stockQuery.value || undefined } })).data;
}
async function open(row) {
    branch.value = row;
    detail.value = null;
    stockQuery.value = '';
    Object.assign(edit, { name: row.name, is_active: row.is_active });
    await load();
}
let timer;
watch(stockQuery, () => {
    clearTimeout(timer);
    timer = setTimeout(load, 250);
});
function save() {
    edit.put(route('admin.branches.update', branch.value.id), { preserveScroll: true, onSuccess: () => (branch.value = null) });
}
async function renew() {
    const { data } = await axios.post(route('admin.branches.token', branch.value.id));
    issued.value = { name: branch.value.name, token: data.token };
    branch.value = null;
}
const copied = ref(false);
async function copy(text) {
    await navigator.clipboard?.writeText(text);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <Head :title="t('Branches')" />
    <AdminLayout :title="t('Branches')">
        <UiPageHeader :title="t('Branches')" :description="t('Shops that send their sales and stock to this server, and take its products and prices.')">
            <UiButton v-if="canManage" icon="plus" @click="adding = true">{{ t('Add a branch') }}</UiButton>
        </UiPageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Sales today, all branches')" :value="money(totals.today)" icon="banknote" tone="primary" />
            <UiStatCard :label="t('Last 7 days')" :value="money(totals.week)" icon="chart-column" tone="info" />
            <UiStatCard :label="t('Not heard from')" :value="String(totals.offline)" icon="wifi-off" :tone="totals.offline ? 'danger' : 'success'" :hint="t('No contact for 15 minutes')" />
        </div>

        <UiCard :padded="false">
            <UiTable clickable :rows="branches" :columns="[{ key: 'name', label: t('Branch') }, { key: 'last_seen_at', label: t('Last contact') }, { key: 'pending', label: t('Waiting to send'), align: 'end' }, { key: 'orders_today', label: t('Orders today'), align: 'end' }, { key: 'today', label: t('Sales today'), align: 'end' }, { key: 'week', label: t('Last 7 days'), align: 'end' }]" @row-click="open">
                <template #cell-name="{ row }">
                    <span class="inline-flex items-center gap-2">
                        <span class="font-semibold">{{ row.name }}</span>
                        <span class="num text-xs text-muted" dir="ltr">{{ row.code }}</span>
                        <UiBadge v-if="!row.is_active" tone="neutral">{{ t('Off') }}</UiBadge>
                    </span>
                </template>
                <template #cell-last_seen_at="{ row }">
                    <span class="inline-flex items-center gap-2 text-sm">
                        <span class="size-2 rounded-full" :class="row.stale ? 'bg-danger' : 'bg-success'" />
                        <span class="num text-muted">{{ when(row.last_seen_at) }}</span>
                    </span>
                </template>
                <template #cell-pending="{ row }"><span class="num" :class="row.pending ? 'font-semibold text-warning' : 'text-muted'">{{ row.pending }}</span></template>
                <template #cell-orders_today="{ row }"><span class="num">{{ row.orders_today }}</span></template>
                <template #cell-today="{ row }"><span class="num font-semibold">{{ money(row.today) }}</span></template>
                <template #cell-week="{ row }"><span class="num text-muted">{{ money(row.week) }}</span></template>
                <template #empty><UiEmptyState icon="store" :title="t('No branches yet')" :description="t('Add a branch, then paste its token on the branch server under Head office sync.')" /></template>
            </UiTable>
        </UiCard>

        <UiModal v-model="adding" :title="t('Add a branch')">
            <form id="branch-form" class="space-y-4" @submit.prevent="add">
                <UiInput v-model="form.name" :label="t('Name')" :placeholder="t('For example Mansour branch')" :error="errors.name" required />
                <UiInput v-model="form.code" dir="ltr" :label="t('Code')" :hint="t('Letters and numbers, for example BGD2')" :error="errors.code" required />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="adding = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="branch-form" icon="plus" :loading="saving">{{ t('Add') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!issued" :title="issued?.name" @update:model-value="issued = null">
            <div v-if="issued" class="space-y-4 text-sm">
                <p>{{ t('On the branch server open Head office sync and enter:') }}</p>
                <div class="space-y-1">
                    <p class="text-muted">{{ t('Head office address') }}</p>
                    <p class="num rounded-control bg-ink/5 p-2 font-mono" dir="ltr">{{ hqUrl }}</p>
                </div>
                <div class="space-y-1">
                    <p class="text-muted">{{ t('Branch token') }}</p>
                    <div class="flex gap-2">
                        <p class="num flex-1 break-all rounded-control bg-ink/5 p-2 font-mono" dir="ltr">{{ issued.token }}</p>
                        <UiButton variant="secondary" size="sm" :icon="copied ? 'check' : 'copy'" @click="copy(issued.token)">{{ t('Copy') }}</UiButton>
                    </div>
                </div>
                <p class="text-warning">{{ t('The token is shown only now. If it is lost, make a new one.') }}</p>
            </div>
            <template #footer><UiButton @click="issued = null">{{ t('Done') }}</UiButton></template>
        </UiModal>

        <UiModal :model-value="!!branch" :title="branch?.name" size="lg" @update:model-value="branch = null">
            <div v-if="branch" class="space-y-6">
                <form v-if="canManage" class="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end" @submit.prevent="save">
                    <UiInput v-model="edit.name" :label="t('Name')" :error="edit.errors.name" />
                    <UiToggle v-model="edit.is_active" :label="t('Active')" />
                    <div class="flex gap-2">
                        <UiButton type="submit" variant="secondary" size="sm" :loading="edit.processing">{{ t('Save') }}</UiButton>
                        <UiButton variant="ghost" size="sm" icon="key-round" @click="renew">{{ t('New token') }}</UiButton>
                    </div>
                </form>
                <p v-if="!detail" class="text-muted">{{ t('Loading…') }}</p>
                <template v-else>
                    <section>
                        <p class="mb-2 text-sm font-medium text-muted">{{ t('Best sellers, last 7 days') }}</p>
                        <ul v-if="detail.top.length" class="divide-y divide-line">
                            <li v-for="p in detail.top" :key="p.product" class="flex items-center gap-3 py-2 text-sm">
                                <span class="flex-1">{{ p.name }}</span>
                                <span class="num text-muted">× {{ qty(p.quantity) }}</span>
                                <span class="num w-28 text-end font-semibold">{{ money(Number(p.total)) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted">{{ t('No sales yet') }}</p>
                    </section>
                    <section>
                        <p class="mb-2 text-sm font-medium text-muted">{{ t('Latest orders') }}</p>
                        <ul v-if="detail.orders.length" class="divide-y divide-line">
                            <li v-for="o in detail.orders" :key="o.number" class="flex items-center gap-3 py-2 text-sm">
                                <span class="num flex-1" dir="ltr">{{ o.number }}</span>
                                <UiBadge v-if="o.is_refund" tone="danger">{{ t('Refund') }}</UiBadge>
                                <span class="text-xs text-muted">{{ o.payments.map((p) => p.name).join(' · ') }}</span>
                                <span class="num text-xs text-muted">{{ when(o.ordered_at) }}</span>
                                <span class="num w-28 text-end font-semibold">{{ money(o.total) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted">{{ t('No sales yet') }}</p>
                    </section>
                    <section>
                        <div class="mb-2 flex items-center gap-3">
                            <p class="flex-1 text-sm font-medium text-muted">{{ t('Stock at this branch') }} <span class="num text-xs">· {{ when(detail.stock_at) }}</span></p>
                            <UiInput v-model="stockQuery" type="search" :placeholder="t('Product or SKU')" class="w-56" />
                        </div>
                        <ul v-if="detail.stock.length" class="divide-y divide-line">
                            <li v-for="s in detail.stock" :key="s.sku" class="flex items-center gap-3 py-2 text-sm">
                                <span class="flex flex-1 items-center gap-2">{{ s.name }}<span class="num text-xs text-muted" dir="ltr">{{ s.sku }}</span></span>
                                <span class="num w-24 text-end font-semibold" :class="Number(s.quantity) <= 0 ? 'text-danger' : ''">{{ qty(s.quantity) }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-muted">{{ t('Nothing found') }}</p>
                    </section>
                </template>
            </div>
        </UiModal>
    </AdminLayout>
</template>
