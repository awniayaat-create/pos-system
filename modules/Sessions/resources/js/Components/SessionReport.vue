<script setup>
// X / Z report of a session. Used in the back office and on the cashier screen.
import { UiBadge } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

defineProps({ report: { type: Object, required: true } });
const { t } = useTrans();
const { money, foreignMoney } = useMoney();
const foreign = (p) => foreignMoney(p.foreign_amount, p.currency);
const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');
</script>

<template>
    <div class="space-y-5 text-sm">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-lg font-semibold">{{ report.session.name }} · {{ report.session.register }}</p>
                <p class="text-muted">{{ when(report.session.opened_at) }} → {{ when(report.session.closed_at) }}</p>
            </div>
            <UiBadge :tone="report.session.state === 'opened' ? 'success' : 'neutral'">{{ report.session.state === 'opened' ? t('Open') : t('Closed') }}</UiBadge>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-control bg-surface-2 p-3"><p class="text-muted">{{ t('Sales') }}</p><p class="num text-base font-semibold">{{ money(report.sales.sales_total) }}</p><p class="text-xs text-muted">{{ report.sales.orders_count }} {{ t('orders') }}</p></div>
            <div class="rounded-control bg-surface-2 p-3"><p class="text-muted">{{ t('Refunds') }}</p><p class="num text-base font-semibold text-danger">{{ money(report.sales.refunds_total) }}</p><p class="text-xs text-muted">{{ report.sales.refunds_count }}</p></div>
            <div class="rounded-control bg-surface-2 p-3"><p class="text-muted">{{ t('Discounts') }}</p><p class="num text-base font-semibold">{{ money(report.sales.discount_total) }}</p></div>
            <div class="rounded-control bg-surface-2 p-3"><p class="text-muted">{{ t('Net total') }}</p><p class="num text-base font-semibold text-primary">{{ money(report.sales.total) }}</p></div>
        </div>

        <div>
            <p class="mb-2 font-semibold">{{ t('Payments') }}</p>
            <div v-for="p in report.payments" :key="p.method_id" class="flex justify-between border-b border-line/60 py-1.5 last:border-0">
                <span>{{ p.name }}</span>
                <span class="num"><span v-if="p.foreign_amount != null" class="me-2 font-semibold" dir="ltr">{{ foreign(p) }}</span>{{ money(p.amount) }}</span>
            </div>
            <p v-if="!report.payments.length" class="text-muted">—</p>
        </div>

        <div v-if="report.sales.taxes?.length">
            <p class="mb-2 font-semibold">{{ t('Taxes') }}</p>
            <div v-for="tx in report.sales.taxes" :key="tx.id ?? tx.name" class="flex justify-between py-1">
                <span>{{ tx.name }} <span class="text-muted">({{ t('on') }} {{ money(tx.base) }})</span></span><span class="num">{{ money(tx.amount) }}</span>
            </div>
        </div>

        <div class="rounded-card border border-line p-4">
            <p class="mb-2 font-semibold">{{ t('Cash drawer') }}</p>
            <div class="space-y-1">
                <div class="flex justify-between"><span>{{ t('Opening cash') }}</span><span class="num">{{ money(report.cash.opening) }}</span></div>
                <div class="flex justify-between"><span>{{ t('Cash payments') }}</span><span class="num">{{ money(report.cash.payments) }}</span></div>
                <div class="flex justify-between"><span>{{ t('Cash in') }}</span><span class="num">{{ money(report.cash.in) }}</span></div>
                <div class="flex justify-between"><span>{{ t('Cash out') }}</span><span class="num">−{{ money(report.cash.out) }}</span></div>
                <div class="flex justify-between border-t border-line pt-1 font-semibold"><span>{{ t('Expected in drawer') }}</span><span class="num">{{ money(report.cash.expected) }}</span></div>
                <template v-if="report.cash.counted !== null">
                    <div class="flex justify-between"><span>{{ t('Counted') }}</span><span class="num">{{ money(report.cash.counted) }}</span></div>
                    <div class="flex justify-between font-semibold" :class="report.cash.difference === 0 ? 'text-success' : 'text-danger'">
                        <span>{{ t('Difference') }}</span><span class="num">{{ money(report.cash.difference) }}</span>
                    </div>
                    <p v-if="report.cash.difference_reason" class="text-muted">{{ report.cash.difference_reason }}</p>
                </template>
            </div>
        </div>

        <div v-if="report.moves?.length">
            <p class="mb-2 font-semibold">{{ t('Cash in / out') }}</p>
            <div v-for="(m, i) in report.moves" :key="i" class="flex justify-between py-1">
                <span>{{ m.reason }} <span class="text-muted">· {{ m.user }}</span></span>
                <span class="num" :class="m.type === 'in' ? 'text-success' : 'text-danger'">{{ m.type === 'in' ? '+' : '−' }}{{ money(m.amount) }}</span>
            </div>
        </div>
    </div>
</template>
