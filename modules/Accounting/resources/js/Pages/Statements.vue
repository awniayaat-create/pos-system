<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiIcon, UiInput, UiPageHeader, UiStatCard } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ filters: Object, pnl: Object, balance: Object, trial: Object });
const { t } = useTrans();
const { money } = useMoney();
const tab = ref('pnl');
const from = ref(props.filters.from);
const to = ref(props.filters.to);
const apply = () => router.get(route('admin.accounting.statements'), { from: from.value, to: to.value }, { preserveState: true, replace: true });
const shown = (rows) => rows.filter((r) => r.balance || r.depth === 0);
const print = () => window.print();
</script>

<template>
    <Head :title="t('Financial statements')" />
    <AdminLayout :title="t('Financial statements')">
        <UiPageHeader :title="t('Financial statements')" :description="t('Income statement, balance sheet and trial balance from the journal.')">
            <UiButton variant="secondary" icon="printer" @click="print">{{ t('Print') }}</UiButton>
        </UiPageHeader>
        <form class="mb-4 flex flex-wrap items-end gap-3 print:hidden" @submit.prevent="apply">
            <UiInput v-model="from" type="date" :label="t('From')" />
            <UiInput v-model="to" type="date" :label="t('To')" />
            <UiButton type="submit">{{ t('Show') }}</UiButton>
        </form>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Income')" :value="money(pnl.total_income)" icon="trending-up" tone="success" />
            <UiStatCard :label="t('Expenses')" :value="money(pnl.total_expense)" icon="receipt-text" tone="warning" />
            <UiStatCard :label="pnl.net >= 0 ? t('Net profit') : t('Net loss')" :value="money(pnl.net)" icon="scale" :tone="pnl.net >= 0 ? 'primary' : 'danger'" />
        </div>

        <div class="mb-4 flex gap-2 print:hidden">
            <UiButton v-for="x in [['pnl', t('Income statement')], ['balance', t('Balance sheet')], ['trial', t('Trial balance')]]" :key="x[0]" :variant="tab === x[0] ? 'primary' : 'secondary'" @click="tab = x[0]">{{ x[1] }}</UiButton>
        </div>

        <UiCard v-if="tab === 'pnl'">
            <h2 class="mb-1 text-lg font-semibold">{{ t('Income statement') }}</h2>
            <p class="num mb-4 text-sm text-muted">{{ filters.from }} — {{ filters.to }}</p>
            <table class="w-full text-sm">
                <tbody>
                    <tr v-for="r in shown(pnl.income)" :key="r.id" class="border-b border-line/60"><td class="py-2" :style="{ paddingInlineStart: `${r.depth}rem` }" :class="{ 'font-semibold': r.is_group }"><span class="num text-muted">{{ r.code }}</span> {{ r.name }}</td><td class="num py-2 text-end" :class="{ 'font-semibold': r.is_group }">{{ money(r.balance) }}</td></tr>
                    <tr v-for="r in shown(pnl.expense)" :key="r.id" class="border-b border-line/60"><td class="py-2" :style="{ paddingInlineStart: `${r.depth}rem` }" :class="{ 'font-semibold': r.is_group }"><span class="num text-muted">{{ r.code }}</span> {{ r.name }}</td><td class="num py-2 text-end" :class="{ 'font-semibold': r.is_group }">({{ money(r.balance) }})</td></tr>
                    <tr class="text-base font-bold"><td class="py-3">{{ pnl.net >= 0 ? t('Net profit') : t('Net loss') }}</td><td class="num py-3 text-end" :class="pnl.net >= 0 ? 'text-success' : 'text-danger'">{{ money(pnl.net) }}</td></tr>
                </tbody>
            </table>
        </UiCard>

        <UiCard v-else-if="tab === 'balance'">
            <div class="mb-4 flex items-center justify-between">
                <div><h2 class="text-lg font-semibold">{{ t('Balance sheet') }}</h2><p class="num text-sm text-muted">{{ t('As of') }} {{ filters.to }}</p></div>
                <span class="inline-flex items-center gap-1 text-sm" :class="balance.balanced ? 'text-success' : 'text-danger'"><UiIcon :name="balance.balanced ? 'circle-check' : 'triangle-alert'" :size="16" /> {{ balance.balanced ? t('Balanced') : t('Not balanced') }}</span>
            </div>
            <div class="grid gap-6 lg:grid-cols-2">
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="r in shown(balance.assets)" :key="r.id" class="border-b border-line/60"><td class="py-2" :style="{ paddingInlineStart: `${r.depth}rem` }" :class="{ 'font-semibold': r.is_group }"><span class="num text-muted">{{ r.code }}</span> {{ r.name }}</td><td class="num py-2 text-end">{{ money(r.balance) }}</td></tr>
                        <tr class="font-bold"><td class="py-3">{{ t('Total assets') }}</td><td class="num py-3 text-end">{{ money(balance.total_assets) }}</td></tr>
                    </tbody>
                </table>
                <table class="w-full text-sm">
                    <tbody>
                        <tr v-for="r in shown(balance.liabilities)" :key="r.id" class="border-b border-line/60"><td class="py-2" :style="{ paddingInlineStart: `${r.depth}rem` }" :class="{ 'font-semibold': r.is_group }"><span class="num text-muted">{{ r.code }}</span> {{ r.name }}</td><td class="num py-2 text-end">{{ money(r.balance) }}</td></tr>
                        <tr class="border-b border-line/60"><td class="py-2">{{ t('Result to date (not yet closed)') }}</td><td class="num py-2 text-end">{{ money(balance.result) }}</td></tr>
                        <tr class="font-bold"><td class="py-3">{{ t('Total liabilities and equity') }}</td><td class="num py-3 text-end">{{ money(balance.total_liabilities + balance.total_equity + balance.result) }}</td></tr>
                    </tbody>
                </table>
            </div>
        </UiCard>

        <UiCard v-else :padded="false">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-line text-muted"><th class="px-4 py-3 text-start font-medium">{{ t('Account') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Debit') }}</th><th class="px-4 py-3 text-end font-medium">{{ t('Credit') }}</th></tr></thead>
                <tbody>
                    <tr v-for="r in trial.rows" :key="r.id" class="border-b border-line/60"><td class="px-4 py-2"><a :href="route('admin.accounting.journal', { account: r.id, from: filters.from, to: filters.to })" class="hover:underline"><span class="num text-muted">{{ r.code }}</span> {{ r.name }}</a></td><td class="num px-4 py-2 text-end">{{ money(r.debit) }}</td><td class="num px-4 py-2 text-end">{{ money(r.credit) }}</td></tr>
                    <tr class="font-bold"><td class="px-4 py-3">{{ t('Total') }}</td><td class="num px-4 py-3 text-end">{{ money(trial.debit) }}</td><td class="num px-4 py-3 text-end">{{ money(trial.credit) }}</td></tr>
                </tbody>
            </table>
        </UiCard>
    </AdminLayout>
</template>
