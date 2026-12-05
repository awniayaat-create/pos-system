<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiPagination, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ members: Object, filters: Object, rules: Object, totals: Object, canAdjust: Boolean });
const { t } = useTrans();
const { money } = useMoney();
const q = ref(props.filters.q ?? '');
let timer;
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('admin.loyalty.members'), { q: q.value || undefined }, { preserveState: true, replace: true }), 250);
});

const reasons = { earn: 'Earned', unearn: 'Sale refunded', spend: 'Paid with points', refund: 'Points given back', adjust: 'Correction' };
const member = ref(null);
const moves = ref([]);
async function open(row) {
    member.value = row;
    moves.value = [];
    form.reset();
    form.clearErrors();
    moves.value = (await axios.get(route('admin.loyalty.members.history', row.customer_id))).data.moves;
}

// Points for a customer not in the list yet: search them first.
const adding = ref(false);
const search = ref('');
const found = ref([]);
watch(search, async (v) => {
    found.value = v.trim() ? (await axios.get(route('admin.loyalty.customers'), { params: { q: v } })).data.customers : [];
});
function pick(c) {
    adding.value = false;
    search.value = '';
    open({ customer_id: c.id, name: c.name, phone: c.phone, points: 0, earned_total: 0, value: 0 });
}

const form = useForm({ points: '', note: '' });
function adjust() {
    form.post(route('admin.loyalty.members.adjust', member.value.customer_id), { preserveScroll: true, onSuccess: () => (member.value = null) });
}
const when = (iso) => new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' });
</script>

<template>
    <Head :title="t('Loyalty points')" />
    <AdminLayout :title="t('Loyalty points')">
        <UiPageHeader :title="t('Loyalty points')" :description="t('Customers earn points when they buy and pay with them later.')">
            <UiButton v-if="canAdjust" variant="secondary" icon="plus" @click="adding = true">{{ t('Give points') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Points not spent')" :value="String(totals.points)" icon="award" />
            <UiStatCard :label="t('Worth')" :value="money(totals.points * rules.point_value)" icon="wallet" tone="warning" />
            <UiStatCard :label="t('Customers with points')" :value="String(totals.members)" icon="users-round" tone="info" />
        </div>
        <p class="mb-4 text-sm text-muted">
            {{ t('Every :spend spent earns one point; one point pays :value.', { spend: money(rules.earn_per), value: money(rules.point_value) }) }}
            <span v-if="!rules.enabled" class="font-medium text-warning">{{ t('Earning points is switched off in the settings.') }}</span>
        </p>

        <UiCard :padded="false">
            <div class="border-b border-line p-4"><UiInput v-model="q" type="search" :placeholder="t('Search name or phone')" /></div>
            <UiTable clickable :rows="members.data" :columns="[{ key: 'name', label: t('Customer') }, { key: 'phone', label: t('Phone') }, { key: 'earned_total', label: t('Earned in all'), align: 'end' }, { key: 'points', label: t('Points'), align: 'end' }, { key: 'value', label: t('Worth'), align: 'end' }]" @row-click="open">
                <template #cell-name="{ row }"><span class="font-medium">{{ row.name }}</span></template>
                <template #cell-phone="{ row }"><span class="num text-muted" dir="ltr">{{ row.phone ?? '—' }}</span></template>
                <template #cell-earned_total="{ row }"><span class="num text-muted">{{ row.earned_total }}</span></template>
                <template #cell-points="{ row }"><span class="num font-semibold">{{ row.points }}</span></template>
                <template #cell-value="{ row }"><span class="num">{{ money(row.value) }}</span></template>
                <template #empty><UiEmptyState icon="award" :title="t('No points yet')" :description="t('Choose a customer on the cashier screen and their sales earn points.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="members.links" /></div>
        </UiCard>

        <UiModal :model-value="!!member" :title="member?.name" size="lg" @update:model-value="member = null">
            <div v-if="member" class="space-y-5">
                <div class="flex items-baseline gap-3"><span class="num text-3xl font-bold">{{ member.points }}</span><span class="text-muted">{{ t('points') }} · {{ money(member.value) }}</span></div>
                <form v-if="canAdjust" id="adjust-form" class="grid gap-3 rounded-card border border-line p-4 sm:grid-cols-[8rem_1fr]" @submit.prevent="adjust">
                    <UiInput v-model="form.points" type="number" :label="t('Points')" :hint="t('Minus to take off')" :error="form.errors.points" />
                    <UiInput v-model="form.note" :label="t('Reason')" :error="form.errors.note" required />
                </form>
                <div>
                    <p class="mb-2 text-sm font-medium text-muted">{{ t('History') }}</p>
                    <p v-if="!moves.length" class="text-sm text-muted">—</p>
                    <ul class="divide-y divide-line">
                        <li v-for="m in moves" :key="m.id" class="flex items-center gap-3 py-2 text-sm">
                            <span class="flex-1">{{ t(reasons[m.reason] ?? m.reason) }}<span v-if="m.note" class="text-muted"> · {{ m.note }}</span></span>
                            <span class="num text-xs text-muted">{{ when(m.at) }}</span>
                            <span class="num w-16 text-end font-semibold" :class="m.points > 0 ? 'text-success' : 'text-danger'">{{ m.points > 0 ? '+' : '' }}{{ m.points }}</span>
                        </li>
                    </ul>
                </div>
            </div>
            <template #footer>
                <UiButton variant="secondary" @click="member = null">{{ t('Close') }}</UiButton>
                <UiButton v-if="canAdjust" type="submit" form="adjust-form" :loading="form.processing" :disabled="!form.points || !form.note">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>

        <UiModal v-model="adding" :title="t('Give points')">
            <UiInput v-model="search" type="search" :label="t('Customer')" :placeholder="t('Search name or phone')" />
            <ul class="mt-2 divide-y divide-line">
                <li v-for="c in found" :key="c.id"><button type="button" class="flex w-full justify-between px-2 py-2 text-start hover:bg-ink/5" @click="pick(c)"><span>{{ c.name }}</span><span class="num text-muted" dir="ltr">{{ c.phone }}</span></button></li>
            </ul>
        </UiModal>
    </AdminLayout>
</template>
