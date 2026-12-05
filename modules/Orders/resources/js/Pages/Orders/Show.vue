<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiPageHeader, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

defineProps({ order: Object });
const { t } = useTrans();
const { money } = useMoney();
const flagText = {
    price_not_allowed: 'Price changed without permission',
    discount_not_allowed: 'Discount given without permission',
    refund_not_allowed: 'Refund made without permission',
    total_mismatch: 'The register and the server computed different totals',
    credit_limit: 'Sold on credit beyond the customer\'s limit',
    option_unknown: 'A product option no longer exists',
    stored_value: 'A gift card or the points did not cover the payment',
};
</script>

<template>
    <Head :title="order.number" />
    <AdminLayout :title="t('Orders')">
        <UiPageHeader :title="order.number" :description="`${order.cashier} · ${new Date(order.ordered_at).toLocaleString()}`">
            <UiButton variant="secondary" icon="arrow-left" :href="route('admin.orders.index')">{{ t('Back') }}</UiButton>
        </UiPageHeader>
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div v-if="order.flags.length" class="rounded-card border border-warning/40 bg-warning/10 p-4 text-sm">
                    <p class="mb-1 font-semibold text-warning">{{ t('Needs a look') }}</p>
                    <p v-for="(f, i) in order.flags" :key="i">• {{ t(flagText[f.type] ?? f.type) }}</p>
                </div>
                <UiCard :title="t('Lines')" :padded="false">
                    <UiTable :rows="order.lines" :columns="[{ key: 'name', label: t('Product') }, { key: 'quantity', label: t('Qty'), align: 'end' }, { key: 'unit_price', label: t('Price'), align: 'end' }, { key: 'discount', label: t('Discount'), align: 'end' }, { key: 'total', label: t('Total'), align: 'end' }]">
                        <template #cell-quantity="{ row }">{{ parseFloat(row.quantity) }}</template>
                        <template #cell-unit_price="{ row }">{{ money(row.unit_price) }}</template>
                        <template #cell-discount="{ row }">{{ row.discount ? money(row.discount) : '—' }}</template>
                        <template #cell-total="{ row }"><span class="font-medium">{{ money(row.total) }}</span></template>
                    </UiTable>
                </UiCard>
            </div>
            <div class="space-y-6">
                <UiCard :title="t('Summary')">
                    <div class="space-y-1.5 text-sm">
                        <div v-if="order.is_refund" class="mb-2"><UiBadge tone="danger">{{ t('Refund of') }} {{ order.refund_of }}</UiBadge></div>
                        <div class="flex justify-between"><span class="text-muted">{{ t('Subtotal') }}</span><span class="num">{{ money(order.subtotal) }}</span></div>
                        <div class="flex justify-between"><span class="text-muted">{{ t('Taxes') }}</span><span class="num">{{ money(order.tax) }}</span></div>
                        <div class="flex justify-between"><span class="text-muted">{{ t('Discounts') }}</span><span class="num">{{ money(order.discount) }}</span></div>
                        <div v-if="order.rounding" class="flex justify-between"><span class="text-muted">{{ t('Rounding') }}</span><span class="num">{{ money(order.rounding) }}</span></div>
                        <div class="flex justify-between border-t border-line pt-2 text-lg font-bold"><span>{{ t('Total') }}</span><span class="num">{{ money(order.total) }}</span></div>
                    </div>
                </UiCard>
                <UiCard :title="t('Payments')">
                    <div v-for="(p, i) in order.payments" :key="i" class="flex justify-between py-1 text-sm"><span>{{ p.name }}</span><span class="num">{{ money(p.amount) }}</span></div>
                    <div v-if="order.change" class="flex justify-between py-1 text-sm text-muted"><span>{{ t('Change') }}</span><span class="num">{{ money(order.change) }}</span></div>
                </UiCard>
                <UiCard v-if="order.refunds.length" :title="t('Refunds')">
                    <Link v-for="r in order.refunds" :key="r.id" :href="route('admin.orders.show', r.id)" class="flex justify-between py-1 text-sm text-primary hover:underline"><span class="num">{{ r.number }}</span><span class="num">{{ money(r.total) }}</span></Link>
                </UiCard>
            </div>
        </div>
    </AdminLayout>
</template>
