<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { fromMajor, toMajor } from '@/pos-app/engine/money';

const props = defineProps({ plans: Object, state: String, overdue: Object, canManage: Boolean, step: Number });
const { t } = useTrans();
const { money, currency } = useMoney();
const dec = () => currency().decimals;
const day = (d) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString(document.documentElement.lang || undefined, { dateStyle: 'medium' }) : '—');
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));
const tabs = [['active', 'Running'], ['overdue', 'Late'], ['done', 'Finished'], ['all', 'All']];
const go = (state) => router.get(route('admin.installments.index'), { state }, { preserveState: true, replace: true });

// New plan
const creating = ref(false);
const q = ref('');
const found = ref([]);
const customer = ref(null);
let timer;
watch(q, (v) => {
    clearTimeout(timer);
    timer = setTimeout(async () => (found.value = v ? (await axios.get(route('admin.installments.customers'), { params: { q: v } })).data : []), 250);
});
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ customer_id: null, title: '', total: '', count: 6, frequency: 'monthly', starts_on: today, note: '' });
function pick(c) {
    customer.value = c;
    form.customer_id = c.id;
    form.total = c.uncovered ? toMajor(c.uncovered, dec()) : '';
    q.value = '';
    found.value = [];
}
// The same split as the server: equal parts rounded to the cash step, the last takes the rest.
const preview = computed(() => {
    const total = form.total ? fromMajor(String(form.total), dec()) : 0;
    const count = Number(form.count) || 0;
    if (!total || count < 1) return [];
    const part = props.step > 1 ? Math.floor(Math.floor(total / count) / props.step) * props.step : Math.floor(total / count);
    const start = new Date(`${form.starts_on}T12:00:00`);
    return Array.from({ length: count }, (_, i) => {
        const d = new Date(start);
        if (form.frequency === 'weekly') d.setDate(d.getDate() + 7 * i);
        else {
            const want = d.getMonth() + i;
            d.setMonth(want);
            if (d.getMonth() !== ((want % 12) + 12) % 12) d.setDate(0); // 31 Jan + 1 month → 28/29 Feb
        }
        return { seq: i + 1, due_on: d.toISOString().slice(0, 10), amount: i === count - 1 ? total - part * (count - 1) : part };
    });
});
function save() {
    form.transform((d) => ({ ...d, total: fromMajor(String(d.total || '0'), dec()), step: props.step }))
        .post(route('admin.installments.store'), { preserveScroll: true, onSuccess: () => { creating.value = false; form.reset(); customer.value = null; } });
}

// One plan
const plan = ref(null);
const dues = ref([]);
async function open(row) {
    plan.value = row;
    dues.value = (await axios.get(route('admin.installments.show', row.id))).data.dues;
}
const busy = reactive({ remind: false });
async function remind(link = false) {
    busy.remind = true;
    const win = window.open('about:blank', '_blank');
    try {
        const { data } = await axios.post(route('admin.installments.remind', plan.value.id), { link });
        if (data.link) win.location = data.link;
        else {
            win.close();
            toast(data.ok ? 'success' : 'error', data.ok ? t('Sent') : data.error);
        }
    } catch (e) {
        win.close();
        toast('error', e.response?.data?.message ?? e.message);
    } finally {
        busy.remind = false;
    }
}
function cancel() {
    if (!window.confirm(t('Cancel these installments? The debt stays on the customer\'s account.'))) return;
    router.post(route('admin.installments.cancel', plan.value.id), {}, { preserveScroll: true, onSuccess: () => (plan.value = null) });
}
</script>

<template>
    <Head :title="t('Installments')" />
    <AdminLayout :title="t('Installments')">
        <UiPageHeader :title="t('Installments')" :description="t('Split what a customer owes into monthly or weekly payments. Payments on the customer\'s account settle the oldest installment first.')">
            <UiButton v-if="canManage" icon="plus" @click="creating = true">{{ t('New installments') }}</UiButton>
        </UiPageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Overdue installments')" :value="money(overdue.amount)" icon="calendar-days" :tone="overdue.count ? 'danger' : 'success'" :hint="overdue.count ? t(':n installments past their date', { n: overdue.count }) : t('Nothing late')" />
        </div>

        <UiCard :padded="false">
            <div class="flex gap-1 border-b border-line p-4">
                <button v-for="[key, label] in tabs" :key="key" type="button" class="rounded-control px-3 py-2 text-sm font-medium" :class="state === key ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" @click="go(key)">{{ t(label) }}</button>
            </div>
            <UiTable clickable :rows="plans.data" :columns="[{ key: 'customer', label: t('Customer') }, { key: 'title', label: t('For') }, { key: 'next_due', label: t('Next payment') }, { key: 'progress', label: t('Paid') }, { key: 'total', label: t('Total'), align: 'end' }]" @row-click="open">
                <template #cell-customer="{ row }"><span class="font-semibold">{{ row.customer }}</span></template>
                <template #cell-title="{ row }"><span class="text-muted">{{ row.title }}</span></template>
                <template #cell-next_due="{ row }">
                    <span class="num text-sm">{{ day(row.next_due) }}</span>
                    <UiBadge v-if="row.late" tone="danger" class="ms-2">{{ t('Late') }} {{ money(row.late) }}</UiBadge>
                    <UiBadge v-else-if="row.status !== 'active'" tone="neutral" class="ms-2">{{ row.status === 'done' ? t('Paid in full') : t('Cancelled') }}</UiBadge>
                </template>
                <template #cell-progress="{ row }">
                    <div class="flex items-center gap-2">
                        <div class="h-2 w-28 overflow-hidden rounded-full bg-ink/10"><div class="h-full rounded-full bg-success" :style="{ width: `${Math.min(100, (row.paid / row.total) * 100)}%` }" /></div>
                        <span class="num text-xs text-muted">{{ money(row.paid) }}</span>
                    </div>
                </template>
                <template #cell-total="{ row }"><span class="num font-semibold">{{ money(row.total) }}</span></template>
                <template #empty><UiEmptyState icon="calendar-days" :title="t('No installments here')" :description="t('Sell on the customer\'s account at the till, then split the debt into installments here.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="plans.links" /></div>
        </UiCard>

        <UiModal v-model="creating" :title="t('New installments')" size="lg">
            <form id="plan-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <div class="relative sm:col-span-2">
                    <UiInput v-if="!customer" v-model="q" type="search" :label="t('Customer')" :placeholder="t('Name or phone')" :error="form.errors.customer_id" />
                    <div v-else class="flex items-center gap-3 rounded-control border border-line p-3">
                        <span class="flex-1 font-semibold">{{ customer.name }}</span>
                        <span class="text-sm text-muted">{{ t('Owes') }} <span class="num font-semibold text-danger">{{ money(customer.balance) }}</span></span>
                        <UiButton variant="ghost" size="sm" icon="x" @click="customer = null; form.customer_id = null" />
                    </div>
                    <ul v-if="found.length" class="absolute inset-x-0 top-full z-10 mt-1 max-h-64 overflow-y-auto rounded-control border border-line bg-surface shadow-card">
                        <li v-for="c in found" :key="c.id">
                            <button type="button" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-ink/5" @click="pick(c)">
                                <span class="flex-1">{{ c.name }} <span class="num text-xs text-muted" dir="ltr">{{ c.phone }}</span></span>
                                <span class="num" :class="c.balance > 0 ? 'text-danger' : 'text-muted'">{{ money(c.balance) }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
                <UiInput v-model="form.title" class="sm:col-span-2" :label="t('For')" :placeholder="t('For example Samsung A55, receipt C01-0042')" :error="form.errors.title" required />
                <UiInput v-model="form.total" inputmode="decimal" :label="t('Amount in installments')" :hint="customer ? t('Not yet in installments: :amount', { amount: money(customer.uncovered) }) : ''" :error="form.errors.total" required />
                <UiInput v-model="form.count" type="number" min="1" max="120" :label="t('Number of installments')" :error="form.errors.count" required />
                <UiSelect v-model="form.frequency" :label="t('Every')" :options="[{ value: 'monthly', label: t('Month') }, { value: 'weekly', label: t('Week') }]" />
                <UiInput v-model="form.starts_on" type="date" :label="t('First payment')" :error="form.errors.starts_on" required />
                <div v-if="preview.length" class="sm:col-span-2">
                    <p class="mb-2 text-sm font-medium text-muted">{{ t('Schedule') }}</p>
                    <div class="grid max-h-48 grid-cols-2 gap-x-6 overflow-y-auto text-sm sm:grid-cols-3">
                        <div v-for="r in preview" :key="r.seq" class="flex justify-between border-b border-line/60 py-1"><span class="num text-muted">{{ r.seq }}. {{ day(r.due_on) }}</span><span class="num font-medium">{{ money(r.amount) }}</span></div>
                    </div>
                </div>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="creating = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="plan-form" icon="save" :loading="form.processing" :disabled="!customer">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!plan" :title="plan ? `${plan.customer} · ${plan.title}` : ''" size="lg" @update:model-value="plan = null">
            <div v-if="plan" class="space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="flex-1 text-sm text-muted">{{ t('Paid') }} <span class="num font-semibold text-ink">{{ money(plan.paid) }}</span> {{ t('of') }} <span class="num">{{ money(plan.total) }}</span></span>
                    <UiButton v-if="plan.status === 'active'" size="sm" variant="secondary" icon="message-circle" :loading="busy.remind" :disabled="!plan.phone" @click="remind(true)">{{ t('Remind on WhatsApp') }}</UiButton>
                    <UiButton v-if="canManage && plan.status === 'active'" size="sm" variant="ghost" @click="cancel">{{ t('Cancel installments') }}</UiButton>
                </div>
                <ul class="divide-y divide-line text-sm">
                    <li v-for="d in dues" :key="d.id" class="flex items-center gap-3 py-2">
                        <span class="num w-6 text-muted">{{ d.seq }}</span>
                        <span class="num flex-1">{{ day(d.due_on) }}</span>
                        <UiBadge v-if="d.paid_at" tone="success">{{ t('Paid') }}</UiBadge>
                        <UiBadge v-else-if="d.late" tone="danger">{{ t('Late') }}</UiBadge>
                        <span v-else-if="d.paid" class="num text-xs text-muted">{{ t('Paid') }} {{ money(d.paid) }}</span>
                        <span class="num w-28 text-end font-semibold">{{ money(d.amount) }}</span>
                    </li>
                </ul>
                <p class="text-xs text-muted">{{ t('Payments are taken as debt payments: at the till (customer → pay debt) or on the customer\'s page.') }}</p>
            </div>
        </UiModal>
    </AdminLayout>
</template>
