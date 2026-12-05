<script setup>
import { Head } from '@inertiajs/vue3';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

defineProps({ shop: String, receipt: Object });
const { t } = useTrans();
const { money, foreignMoney } = useMoney();
const when = (iso) => new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });
const qty = (q) => Number(q).toLocaleString('en-US', { maximumFractionDigits: 3 });
</script>

<template>
    <Head :title="t('Receipt')" />
    <div class="min-h-screen bg-bg px-4 py-8">
        <div class="mx-auto max-w-md">
            <div class="mb-6 flex flex-col items-center gap-2 text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-card bg-primary text-primary-fg shadow-pop"><UiIcon name="receipt" :size="24" /></span>
                <p class="text-lg font-semibold">{{ shop }}</p>
            </div>
            <div v-if="!receipt" class="rounded-card border border-line bg-surface p-6 text-center shadow-card">
                <UiIcon name="hourglass" class="mx-auto mb-2 text-muted" :size="28" />
                <p class="font-medium">{{ t('Your receipt is on its way') }}</p>
                <p class="mt-1 text-sm text-muted">{{ t('The shop has not sent it to the server yet. Open this link again in a few minutes.') }}</p>
            </div>
            <div v-else class="rounded-card border border-line bg-surface p-5 shadow-card">
                <div class="mb-4 flex items-baseline justify-between border-b border-dashed border-line pb-3">
                    <p class="font-semibold">{{ receipt.is_refund ? t('Refund') : t('Receipt') }} <span class="num" dir="ltr">{{ receipt.number }}</span></p>
                    <p class="num text-xs text-muted">{{ when(receipt.ordered_at) }}</p>
                </div>
                <ul class="space-y-2 text-sm">
                    <li v-for="(l, i) in receipt.lines" :key="i" class="flex gap-3">
                        <span class="flex-1">{{ l.name }}<span v-if="l.options?.length" class="block text-xs text-muted">{{ l.options.map((o) => o.name).join('، ') }}</span></span>
                        <span class="num text-muted">{{ qty(l.quantity) }} × {{ money(l.unit_price) }}</span>
                        <span class="num w-24 text-end font-medium">{{ money(l.total) }}</span>
                    </li>
                </ul>
                <div class="mt-4 space-y-1 border-t border-dashed border-line pt-3 text-sm">
                    <div v-if="receipt.discount" class="flex justify-between text-success"><span>{{ t('Discounts') }}</span><span class="num">−{{ money(receipt.discount) }}</span></div>
                    <div v-if="receipt.tax" class="flex justify-between text-muted"><span>{{ t('Taxes') }}</span><span class="num">{{ money(receipt.tax) }}</span></div>
                    <div class="flex items-baseline justify-between"><span class="text-base font-semibold">{{ t('Total') }}</span><span class="num text-2xl font-bold">{{ money(receipt.total) }}</span></div>
                    <div v-for="(p, i) in receipt.payments" :key="i" class="flex justify-between text-muted"><span>{{ p.name }}</span><span class="num"><span v-if="p.foreign_amount" class="me-2 font-medium text-ink" dir="ltr">{{ foreignMoney(p.foreign_amount, p.currency) }}</span>{{ money(p.amount) }}</span></div>
                    <div v-if="receipt.change" class="flex justify-between text-muted"><span>{{ t('Change') }}</span><span class="num">{{ money(receipt.change) }}</span></div>
                </div>
                <p class="mt-5 text-center text-sm text-muted">{{ t('Thank you for your visit') }}</p>
            </div>
        </div>
    </div>
</template>
