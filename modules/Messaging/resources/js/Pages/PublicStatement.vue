<script setup>
import { Head } from '@inertiajs/vue3';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

defineProps({ shop: String, customer: Object, entries: Array });
const { t } = useTrans();
const { money } = useMoney();
const when = (iso) => new Date(iso).toLocaleDateString(document.documentElement.lang || undefined, { dateStyle: 'medium' });
const types = { sale: 'Purchase on account', refund: 'Return', payment: 'Payment', adjustment: 'Correction', opening: 'Opening balance' };
</script>

<template>
    <Head :title="t('Account statement')" />
    <div class="min-h-screen bg-bg px-4 py-8">
        <div class="mx-auto max-w-md">
            <div class="mb-6 flex flex-col items-center gap-2 text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-card bg-primary text-primary-fg shadow-pop"><UiIcon name="user-round" :size="24" /></span>
                <p class="text-lg font-semibold">{{ shop }}</p>
                <p class="text-sm text-muted">{{ t('Account statement') }} · {{ customer.name }}</p>
            </div>
            <div class="mb-4 rounded-card border border-line bg-surface p-5 text-center shadow-card">
                <p class="text-sm text-muted">{{ customer.balance > 0 ? t('You owe') : t('Balance') }}</p>
                <p class="num text-4xl font-bold" :class="customer.balance > 0 ? 'text-danger' : 'text-success'">{{ money(Math.abs(customer.balance)) }}</p>
            </div>
            <div class="rounded-card border border-line bg-surface shadow-card">
                <ul class="divide-y divide-line text-sm">
                    <li v-for="(e, i) in entries" :key="i" class="flex items-center gap-3 px-4 py-3">
                        <span class="flex-1">{{ t(types[e.type] ?? e.type) }}<span v-if="e.reference" class="block text-xs text-muted" dir="auto">{{ e.reference }}</span></span>
                        <span class="num text-xs text-muted">{{ when(e.at) }}</span>
                        <span class="num w-24 text-end font-semibold" :class="e.amount > 0 ? 'text-danger' : 'text-success'">{{ e.amount > 0 ? '+' : '−' }}{{ money(Math.abs(e.amount)) }}</span>
                    </li>
                    <li v-if="!entries.length" class="px-4 py-6 text-center text-muted">{{ t('Nothing here yet') }}</li>
                </ul>
            </div>
        </div>
    </div>
</template>
