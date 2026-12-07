<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';

const props = defineProps({ entries: Object, ledger: Object, accounts: Array, filters: Object });
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();

const f = ref({ ...props.filters });
const apply = () => router.get(route('admin.accounting.journal'), { from: f.value.from, to: f.value.to, account: f.value.account || undefined, q: f.value.q || undefined }, { preserveState: true, replace: true });
const accountOptions = computed(() => props.accounts.map((a) => ({ value: a.id, label: `${a.code} · ${a.name}` })));
const sourceLabel = computed(() => ({ pos_order: t('Sale'), customer_payment: t('Customer payment'), supplier_bill: t('Supplier bill'), supplier_payment: t('Supplier payment'), invoice: t('Invoice'), invoice_payment: t('Invoice payment'), reversal: t('Reversal') }));

const open = ref(false);
const today = new Date().toISOString().slice(0, 10);
const blank = () => ({ account_id: null, debit: '', credit: '', memo: '', partner: '' });
const form = useForm({ date: today, memo: '', lines: [blank(), blank()] });
const totals = computed(() => form.lines.reduce((s, l) => ({ d: s.d + (parseFloat(l.debit) || 0), c: s.c + (parseFloat(l.credit) || 0) }), { d: 0, c: 0 }));
const balanced = computed(() => totals.value.d > 0 && Math.abs(totals.value.d - totals.value.c) < 0.0001);
function newEntry() {
    form.reset();
    form.lines = [blank(), blank()];
    form.clearErrors();
    open.value = true;
}
const save = () => form.post(route('admin.accounting.journal.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
function reverse(entry) {
    if (confirm(t('Post the opposite entry to undo :number?').replace(':number', entry.number))) router.post(route('admin.accounting.journal.reverse', entry.id), {}, { preserveScroll: true });
}
const expanded = ref(null);
</script>

<template>
    <Head :title="t('Journal entries')" />
    <AdminLayout :title="t('Journal entries')">
        <UiPageHeader :title="ledger ? `${ledger.account.code} · ${ledger.account.name}` : t('Journal entries')" :description="ledger ? t('Account ledger with a running balance.') : t('Every sale, purchase and payment as a double entry. Entries are never edited: reverse and post again.')">
            <UiButton v-if="can('accounting.manage')" icon="plus" @click="newEntry">{{ t('New entry') }}</UiButton>
        </UiPageHeader>

        <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="apply">
            <UiInput v-model="f.from" type="date" :label="t('From')" />
            <UiInput v-model="f.to" type="date" :label="t('To')" />
            <UiSelect v-model="f.account" class="w-72" :label="t('Account')" :options="[{ value: null, label: t('All accounts') }, ...accountOptions]" />
            <UiInput v-model="f.q" :label="t('Search')" :placeholder="t('Number or memo')" />
            <UiButton type="submit">{{ t('Show') }}</UiButton>
        </form>

        <UiCard v-if="ledger" :padded="false" class="mb-6">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-line text-muted"><th class="px-4 py-3 text-start font-medium">{{ t('Date') }}</th><th class="px-4 py-3 text-start font-medium">{{ t('Entry') }}</th><th class="px-4 py-3 text-start font-medium">{{ t('Memo') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Debit') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Credit') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Balance') }}</th></tr></thead>
                <tbody>
                    <tr class="border-b border-line/60 text-muted"><td class="px-4 py-2" colspan="5">{{ t('Opening balance') }}</td><td class="num px-4 py-2 text-end">{{ money(ledger.opening) }}</td></tr>
                    <tr v-for="l in ledger.lines" :key="l.id" class="border-b border-line/60">
                        <td class="num px-4 py-2">{{ l.date }}</td><td class="num px-4 py-2">{{ l.number }}</td>
                        <td class="px-4 py-2">{{ l.memo }}<span v-if="l.partner" class="text-muted"> · {{ l.partner }}</span></td>
                        <td class="num px-4 py-2 text-end">{{ l.debit ? money(l.debit) : '' }}</td><td class="num px-4 py-2 text-end">{{ l.credit ? money(l.credit) : '' }}</td><td class="num px-4 py-2 text-end">{{ money(l.balance) }}</td>
                    </tr>
                    <tr class="font-bold"><td class="px-4 py-3" colspan="5">{{ t('Closing balance') }}</td><td class="num px-4 py-3 text-end">{{ money(ledger.closing) }}</td></tr>
                </tbody>
            </table>
        </UiCard>

        <UiCard :padded="false">
            <div v-for="e in entries.data" :key="e.id" class="border-b border-line/60 last:border-0">
                <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-start hover:bg-surface-2" @click="expanded = expanded === e.id ? null : e.id">
                    <span class="num w-24 text-sm text-muted">{{ e.date }}</span>
                    <span class="num w-24 text-sm">{{ e.number }}</span>
                    <span class="flex-1">{{ e.memo }} <span v-if="e.source" class="text-xs text-muted">· {{ sourceLabel[e.source] ?? e.source }}</span></span>
                    <span class="num font-medium">{{ money(e.total) }}</span>
                    <UiIcon :name="expanded === e.id ? 'minus' : 'plus'" :size="16" class="text-muted" />
                </button>
                <div v-if="expanded === e.id" class="bg-surface-2 px-4 pb-3">
                    <table class="w-full text-sm">
                        <tr v-for="l in e.lines" :key="l.id"><td class="py-1"><span class="num text-muted">{{ l.code }}</span> {{ l.account }}<span v-if="l.partner || l.memo" class="text-muted"> · {{ [l.partner, l.memo].filter(Boolean).join(' · ') }}</span></td><td class="num py-1 text-end">{{ l.debit ? money(l.debit) : '' }}</td><td class="num py-1 text-end">{{ l.credit ? money(l.credit) : '' }}</td></tr>
                    </table>
                    <div class="mt-2 flex items-center gap-3 text-xs text-muted">
                        <span v-if="e.user">{{ e.user }}</span>
                        <UiButton v-if="can('accounting.manage') && !e.reversal_of" size="sm" variant="ghost" icon="undo-2" class="ms-auto" @click="reverse(e)">{{ t('Reverse') }}</UiButton>
                    </div>
                </div>
            </div>
            <UiEmptyState v-if="!entries.data.length" icon="book-text" :title="t('No entries in this period')" />
        </UiCard>
        <UiPagination class="mt-4" :links="entries.links" />

        <UiModal v-model="open" :title="t('New entry')" size="lg">
            <form id="entry-form" class="space-y-4" @submit.prevent="save">
                <div class="grid grid-cols-3 gap-3">
                    <UiInput v-model="form.date" type="date" :label="t('Date')" :error="form.errors.date" />
                    <UiInput v-model="form.memo" class="col-span-2" :label="t('Memo')" :placeholder="t('Rent for December, opening capital…')" :error="form.errors.memo" />
                </div>
                <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-12 items-end gap-2">
                    <UiSelect v-model="l.account_id" class="col-span-5" :label="i === 0 ? t('Account') : ''" :options="[{ value: null, label: '—' }, ...accountOptions]" :error="form.errors[`lines.${i}.account_id`]" />
                    <UiInput v-model="l.debit" class="col-span-2" inputmode="decimal" :label="i === 0 ? t('Debit') : ''" @input="l.debit && (l.credit = '')" />
                    <UiInput v-model="l.credit" class="col-span-2" inputmode="decimal" :label="i === 0 ? t('Credit') : ''" @input="l.credit && (l.debit = '')" />
                    <UiInput v-model="l.partner" class="col-span-2" :label="i === 0 ? t('Partner') : ''" />
                    <button type="button" class="col-span-1 rounded-control p-2 text-muted hover:text-danger" :disabled="form.lines.length <= 2" @click="form.lines.splice(i, 1)"><UiIcon name="x" :size="16" /></button>
                </div>
                <div class="flex items-center gap-3">
                    <UiButton variant="secondary" icon="plus" @click="form.lines.push(blank())">{{ t('Add a line') }}</UiButton>
                    <span class="num ms-auto text-sm" :class="balanced ? 'text-success' : 'text-danger'">{{ t('Debit') }} {{ totals.d.toLocaleString() }} · {{ t('Credit') }} {{ totals.c.toLocaleString() }}</span>
                </div>
                <p v-if="form.errors.lines" class="text-sm text-danger">{{ form.errors.lines }}</p>
            </form>
            <template #footer>
                <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
                <UiButton type="submit" form="entry-form" :disabled="!balanced" :loading="form.processing">{{ t('Post') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
