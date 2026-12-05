<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { fromMajor } from '@/pos-app/engine/money';

const props = defineProps({ cards: Object, filters: Object, totals: Object, canIssue: Boolean });
const { t } = useTrans();
const { money, currency } = useMoney();
const filters = reactive({ q: props.filters.q ?? '', state: props.filters.state ?? 'active' });
let timer;
watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.loyalty.cards'), { q: filters.q || undefined, state: filters.state }, { preserveState: true, replace: true }), 250);
});
const tabs = [['active', 'With balance'], ['used', 'Used or off'], ['all', 'All']];

// Issue
const issuing = ref(false);
const issue = useForm({ amount: '', code: '', expires_on: '', note: '' });
function saveIssue() {
    issue.transform((d) => ({ ...d, amount: Math.round(fromMajor(d.amount || '0', currency().decimals)), code: d.code || null, expires_on: d.expires_on || null }))
        .post(route('admin.loyalty.cards.store'), { preserveScroll: true, onSuccess: () => { issuing.value = false; issue.reset(); } });
}

// One card
const card = ref(null);
const moves = ref([]);
const edit = useForm({ is_active: true, expires_on: '', note: '' });
const correction = useForm({ amount: '', note: '' });
async function open(row) {
    card.value = row;
    Object.assign(edit, { is_active: row.is_active, expires_on: row.expires_on ?? '', note: row.note ?? '' });
    correction.reset();
    correction.clearErrors();
    moves.value = (await axios.get(route('admin.loyalty.cards.show', row.id))).data.moves;
}
function saveCard() {
    edit.transform((d) => ({ ...d, expires_on: d.expires_on || null })).put(route('admin.loyalty.cards.update', card.value.id), { preserveScroll: true, onSuccess: () => (card.value = null) });
}
function saveCorrection() {
    correction.transform((d) => ({ ...d, amount: Math.round(fromMajor(d.amount || '0', currency().decimals)) }))
        .post(route('admin.loyalty.cards.adjust', card.value.id), { preserveScroll: true, onSuccess: () => (card.value = null) });
}
const reasons = { issue: 'Issued', spend: 'Paid with the card', refund: 'Back to the card', adjust: 'Correction' };
const problems = { inactive: 'Off', expired: 'Expired' };
const when = (iso) => new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });
</script>

<template>
    <Head :title="t('Gift cards')" />
    <AdminLayout :title="t('Gift cards')">
        <UiPageHeader :title="t('Gift cards')" :description="t('Cards with a balance the customer spends at the till, in one go or a little at a time.')">
            <UiButton v-if="canIssue" icon="plus" @click="issuing = true">{{ t('Issue a gift card') }}</UiButton>
        </UiPageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Gift cards not spent')" :value="money(totals.outstanding)" icon="gift" tone="info" />
        </div>

        <UiCard :padded="false">
            <div class="flex flex-wrap items-center gap-3 border-b border-line p-4">
                <UiInput v-model="filters.q" type="search" dir="ltr" :placeholder="t('Card code')" class="min-w-56 flex-1" />
                <div class="flex gap-1">
                    <button v-for="[key, label] in tabs" :key="key" type="button" class="rounded-control px-3 py-2 text-sm font-medium" :class="filters.state === key ? 'bg-primary/10 text-primary' : 'hover:bg-ink/5'" @click="filters.state = key">{{ t(label) }}</button>
                </div>
            </div>
            <UiTable clickable :rows="cards.data" :columns="[{ key: 'code', label: t('Card code') }, { key: 'customer', label: t('Customer') }, { key: 'expires_on', label: t('Expires') }, { key: 'initial_amount', label: t('Issued for'), align: 'end' }, { key: 'balance', label: t('Balance'), align: 'end' }]" @row-click="open">
                <template #cell-code="{ row }">
                    <span class="num font-semibold tracking-wider" dir="ltr">{{ row.code }}</span>
                    <UiBadge v-if="row.problem" tone="neutral" class="ms-2">{{ t(problems[row.problem]) }}</UiBadge>
                </template>
                <template #cell-customer="{ row }"><span class="text-muted">{{ row.customer ?? '—' }}</span></template>
                <template #cell-expires_on="{ row }"><span class="num text-muted">{{ row.expires_on ?? '—' }}</span></template>
                <template #cell-initial_amount="{ row }"><span class="num text-muted">{{ money(row.initial_amount) }}</span></template>
                <template #cell-balance="{ row }"><span class="num font-semibold">{{ money(row.balance) }}</span></template>
                <template #empty><UiEmptyState icon="gift" :title="t('No gift cards here')" :description="t('Issue a card, give the customer its code, and they pay with it at the till.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="cards.links" /></div>
        </UiCard>

        <UiModal v-model="issuing" :title="t('Issue a gift card')">
            <form id="issue-form" class="space-y-4" @submit.prevent="saveIssue">
                <UiInput v-model="issue.amount" inputmode="decimal" :label="t('Amount')" :error="issue.errors.amount" required />
                <UiInput v-model="issue.code" dir="ltr" :label="t('Card code')" :hint="t('Leave empty for a new random code, or type the code printed on a card.')" :error="issue.errors.code" />
                <UiInput v-model="issue.expires_on" type="date" :label="t('Expires')" :error="issue.errors.expires_on" />
                <UiInput v-model="issue.note" :label="t('Note')" :placeholder="t('For example paid in cash, invoice 120')" />
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="issuing = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="issue-form" icon="gift" :loading="issue.processing">{{ t('Issue') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!card" :title="card?.code" size="lg" @update:model-value="card = null">
            <div v-if="card" class="space-y-5">
                <div class="flex items-baseline gap-3"><span class="num text-3xl font-bold">{{ money(card.balance) }}</span><span class="text-muted">{{ t('of') }} {{ money(card.initial_amount) }}</span></div>
                <form v-if="canIssue" id="card-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveCard">
                    <UiInput v-model="edit.expires_on" type="date" :label="t('Expires')" />
                    <UiInput v-model="edit.note" :label="t('Note')" />
                    <UiToggle v-model="edit.is_active" :label="t('Active')" />
                    <div class="flex justify-end sm:col-span-2"><UiButton type="submit" variant="secondary" size="sm" :loading="edit.processing">{{ t('Save') }}</UiButton></div>
                </form>
                <form v-if="canIssue" class="grid gap-3 rounded-card border border-line p-4 sm:grid-cols-[9rem_1fr_auto] sm:items-end" @submit.prevent="saveCorrection">
                    <UiInput v-model="correction.amount" inputmode="decimal" :label="t('Correction')" :hint="t('Minus to take off')" :error="correction.errors.amount" />
                    <UiInput v-model="correction.note" :label="t('Reason')" :error="correction.errors.note" />
                    <UiButton type="submit" size="sm" :loading="correction.processing" :disabled="!correction.amount || !correction.note">{{ t('Apply') }}</UiButton>
                </form>
                <div>
                    <p class="mb-2 text-sm font-medium text-muted">{{ t('History') }}</p>
                    <ul class="divide-y divide-line">
                        <li v-for="m in moves" :key="m.id" class="flex items-center gap-3 py-2 text-sm">
                            <span class="flex-1">{{ t(reasons[m.reason] ?? m.reason) }}<span v-if="m.note" class="text-muted"> · {{ m.note }}</span></span>
                            <span class="num text-xs text-muted">{{ when(m.at) }}</span>
                            <span class="num w-24 text-end font-semibold" :class="m.amount > 0 ? 'text-success' : 'text-danger'">{{ m.amount > 0 ? '+' : '' }}{{ money(m.amount) }}</span>
                        </li>
                    </ul>
                </div>
            </div>
        </UiModal>
    </AdminLayout>
</template>
