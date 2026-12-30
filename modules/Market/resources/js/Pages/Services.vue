<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiSelect, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import axios from 'axios';
import AccessCode from '../Components/AccessCode.vue';

/** The app's services: who wants to join, who looks for work, and what the wheel of luck gives. */
const props = defineProps({ applications: Array, workers: Array, prizes: Array, problems: Array, shown: Object, stats: Object, commission: Number });
const { t } = useTrans();
const { money } = useMoney();

const waiting = computed(() => ({ join: props.applications.filter((a) => a.state === 'new').length, jobs: props.workers.filter((w) => w.state === 'pending').length, problems: props.problems.filter((p) => p.state === 'new').length }));
const tab = ref(['problems', 'join', 'jobs'].find((k) => waiting.value[k]) ?? 'problems');
const tabs = computed(() => [
    { key: 'problems', label: t('Problems'), icon: 'circle-alert', count: waiting.value.problems },
    { key: 'join', label: t('Join requests'), icon: 'handshake', count: waiting.value.join },
    { key: 'jobs', label: t('Job seekers'), icon: 'briefcase', count: waiting.value.jobs },
    { key: 'wheel', label: t('Wheel of luck'), icon: 'gift', count: 0 },
]);
const vehicles = computed(() => ({ motorcycle: t('Motorcycle'), car: t('Car'), tuktuk: t('Tuk-tuk'), bicycle: t('Bicycle') }));
const kindLabels = computed(() => ({ restaurant: t('Restaurant'), market: t('Supermarket'), sweets: t('Sweets shop'), cafe: t('Café'), pharmacy: t('Pharmacy'), shop: t('Shop') }));
const joinStates = computed(() => ({ new: [t('Waiting for a look'), 'warning'], contacted: [t('Contacted'), 'info'], accepted: [t('Accepted'), 'success'], rejected: [t('Refused'), 'neutral'] }));
const workerStates = computed(() => ({ pending: [t('Waiting for a look'), 'warning'], approved: [t('Shown in the app'), 'success'], rejected: [t('Refused'), 'neutral'] }));

const problemKinds = computed(() => ({
    missing: t('Something is missing'), wrong: t('Something is wrong'), quality: t('Cold or bad food'), late: t('Very late'), not_arrived: t('It did not arrive'),
    driver: t('The driver'), price: t('The price or the money'), other: t('Something else'),
}));
const problemStates = computed(() => ({ new: [t('Waiting for a look'), 'danger'], seen: [t('Being looked at'), 'warning'], solved: [t('Answered'), 'success'] }));
const reply = useForm({ state: 'solved', answer: '', amount: 0 });
function look(row) {
    open.value = { type: 'problems', row };
    reply.defaults({ state: 'solved', answer: row.answer ?? '', amount: 0 });
    reply.reset();
    reply.clearErrors();
}
const answer = () => reply.post(route('admin.market.problems.answer', open.value.row.id), { preserveScroll: true, onSuccess: () => (open.value = null) });

const open = ref(null); // { type, row }
const move = (name, row, state) => router.post(route(name, row.id), { state }, { preserveScroll: true, onSuccess: () => (open.value = null) });
function destroy(name, row, question) {
    if (confirm(question)) router.delete(route(name, row.id), { preserveScroll: true, onSuccess: () => (open.value = prize.value = null) });
}

// ---- accepting opens the account and the store at once ----
const access = ref(null);
const cut = ref(props.commission);
const accepting = ref(false);
const acceptError = ref('');
async function accept(row) {
    accepting.value = true;
    acceptError.value = '';
    try {
        access.value = (await axios.post(route('admin.market.applications.accept', row.id), { commission: cut.value })).data.access;
        open.value = null;
        router.reload({ preserveScroll: true });
    } catch (e) {
        acceptError.value = Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? t('Something went wrong. Try again.');
    } finally {
        accepting.value = false;
    }
}

// ---- the wheel ----
const prize = ref(null);
const blank = { label: '', kind: 'none', fee: 0, min_order: 0, points: 0, weight: 10, sort: 0, is_active: true };
const form = useForm({ ...blank });
const prizeKinds = computed(() => ({ none: t('Nothing (better luck next time)'), code: t('A delivery code'), points: t('Points') }));
const total = computed(() => props.prizes.reduce((s, p) => s + (p.is_active ? p.weight : 0), 0));
const chance = (p) => (p.is_active && total.value ? `${Math.round((p.weight / total.value) * 1000) / 10}%` : '—');
function edit(row = null) {
    prize.value = row ?? {};
    form.clearErrors();
    form.defaults(row ? Object.fromEntries(Object.keys(blank).map((k) => [k, row[k]])) : { ...blank, sort: props.prizes.length });
    form.reset();
}
const save = () => form.post(route('admin.market.prizes.save', prize.value.id ?? undefined), { preserveScroll: true, onSuccess: () => (prize.value = null) });
</script>

<template>
    <Head :title="t('App services')" />
    <AdminLayout :title="t('App services')">
        <UiPageHeader :title="t('App services')" :description="t('Problems with orders, requests to join, people looking for work, the wheel and points. Switch a service off in the settings.')">
            <Link :href="route('admin.market.index')" class="inline-flex h-10 items-center rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5">{{ t('Back') }}</Link>
            <UiButton v-if="tab === 'wheel'" icon="plus" @click="edit()">{{ t('New prize') }}</UiButton>
        </UiPageHeader>

        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <UiStatCard :label="t('Waiting for you')" :value="String(waiting.join + waiting.jobs + waiting.problems)" icon="handshake" />
            <UiStatCard :label="t('Turns of the wheel today')" :value="String(stats.spins)" icon="gift" />
            <UiStatCard :label="t('Points customers hold')" :value="String(stats.points)" icon="star" />
        </div>

        <div class="mb-4 flex gap-2 overflow-x-auto">
            <button v-for="x in tabs" :key="x.key" type="button" class="flex shrink-0 items-center gap-2 rounded-control px-4 py-2 text-sm font-medium" :class="tab === x.key ? 'bg-primary text-primary-fg' : 'bg-surface text-muted'" @click="tab = x.key">
                <UiIcon :name="x.icon" :size="16" /> {{ x.label }} <span v-if="x.count" class="num opacity-70">{{ x.count }}</span>
            </button>
        </div>
        <p v-if="shown[tab] === false" class="mb-4 rounded-control bg-warning/10 px-4 py-3 text-sm text-warning">{{ t('Customers do not see this service now.') }}</p>

        <UiCard v-if="tab === 'problems'" :padded="false">
            <UiTable :rows="problems" :columns="[{ key: 'kind', label: t('Problem') }, { key: 'order', label: t('The order') }, { key: 'date', label: t('Date') }, { key: 'state', label: t('Status') }]" @row-click="look">
                <template #cell-kind="{ row }"><p class="font-medium">{{ problemKinds[row.kind] }}</p><p class="max-w-xs truncate text-xs text-muted">{{ row.note }}</p></template>
                <template #cell-order="{ row }"><p class="num" dir="ltr">{{ row.number }}</p><p class="text-xs text-muted">{{ row.store }} · {{ row.name }}</p></template>
                <template #cell-date="{ row }"><span class="num text-sm">{{ row.date }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="problemStates[row.state][1]">{{ problemStates[row.state][0] }}</UiBadge></template>
                <template #empty><UiEmptyState icon="circle-check" :title="t('No problems')" :description="t('What customers report from their order in the app shows here, with their photo.')" /></template>
            </UiTable>
        </UiCard>

        <UiCard v-else-if="tab === 'join'" :padded="false">
            <UiTable :rows="applications" :columns="[{ key: 'name', label: t('Name') }, { key: 'what', label: t('Wants to join as') }, { key: 'date', label: t('Date') }, { key: 'state', label: t('Status') }]" @row-click="(row) => (open = { type: 'join', row })">
                <template #cell-name="{ row }"><p class="font-medium">{{ row.name }}</p><p class="text-xs text-muted"><span class="num" dir="ltr">{{ row.phone }}</span> · {{ row.city }}</p></template>
                <template #cell-what="{ row }">{{ row.kind === 'driver' ? `${t('Driver')} · ${vehicles[row.vehicle] ?? ''}` : `${row.business} · ${kindLabels[row.business_kind] ?? ''}` }}</template>
                <template #cell-date="{ row }"><span class="num text-sm">{{ row.date }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="joinStates[row.state][1]">{{ joinStates[row.state][0] }}</UiBadge></template>
                <template #empty><UiEmptyState icon="handshake" :title="t('No requests yet')" :description="t('Drivers and shops apply from “Join us” in the app.')" /></template>
            </UiTable>
        </UiCard>

        <UiCard v-else-if="tab === 'jobs'" :padded="false">
            <UiTable :rows="workers" :columns="[{ key: 'name', label: t('Name') }, { key: 'trade_label', label: t('Trade') }, { key: 'date', label: t('Date') }, { key: 'state', label: t('Status') }]" @row-click="(row) => (open = { type: 'jobs', row })">
                <template #cell-name="{ row }"><p class="font-medium">{{ row.name }}</p><p class="text-xs text-muted">{{ row.city }}</p></template>
                <template #cell-date="{ row }"><span class="num text-sm">{{ row.date }}</span></template>
                <template #cell-state="{ row }"><div class="flex gap-1"><UiBadge :tone="workerStates[row.state][1]">{{ workerStates[row.state][0] }}</UiBadge><UiBadge v-if="row.reports" tone="danger">{{ t('Complaints') }} <span class="num">{{ row.reports }}</span></UiBadge></div></template>
                <template #empty><UiEmptyState icon="briefcase" :title="t('Nobody has offered their work yet')" :description="t('People write their profile in the app; it shows once you approve it.')" /></template>
            </UiTable>
        </UiCard>

        <UiCard v-else :padded="false">
            <UiTable :rows="prizes" :columns="[{ key: 'label', label: t('Prize') }, { key: 'gives', label: t('Gives') }, { key: 'chance', label: t('Chance') }, { key: 'state', label: t('Status') }]" @row-click="edit">
                <template #cell-label="{ row }"><p class="font-medium">{{ row.label }}</p></template>
                <template #cell-gives="{ row }">
                    <template v-if="row.kind === 'code'">{{ t('Delivery costs') }}: <span class="num">{{ row.fee ? money(row.fee) : t('Free') }}</span></template>
                    <template v-else-if="row.kind === 'points'"><span class="num">{{ row.points }}</span> {{ t('Points') }}</template>
                    <span v-else class="text-muted">—</span>
                </template>
                <template #cell-chance="{ row }"><span class="num">{{ chance(row) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : 'neutral'">{{ row.is_active ? t('Active') : t('Off') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="gift" :title="t('The wheel has no prizes')" :description="t('It shows in the app once it has two slices or more.')" /></template>
            </UiTable>
        </UiCard>

        <!-- one problem -->
        <UiModal :model-value="open?.type === 'problems'" :title="open?.type === 'problems' ? problemKinds[open.row.kind] : ''" @update:model-value="open = null">
            <form v-if="open?.type === 'problems'" id="answer-form" class="space-y-4 text-sm" @submit.prevent="answer">
                <p v-if="open.row.note" class="whitespace-pre-line rounded-control bg-ink/5 px-4 py-3">{{ open.row.note }}</p>
                <a v-if="open.row.photo" :href="open.row.photo" target="_blank" rel="noopener"><img :src="open.row.photo" :alt="t('Photo')" class="max-h-64 rounded-control" /></a>
                <dl class="grid grid-cols-2 gap-4">
                    <div><dt class="text-muted">{{ t('Customer') }}</dt><dd>{{ open.row.name }} <a v-if="open.row.phone" :href="`tel:${open.row.phone}`" class="num text-primary" dir="ltr">{{ open.row.phone }}</a></dd></div>
                    <div><dt class="text-muted">{{ t('Store') }}</dt><dd>{{ open.row.store ?? '—' }} <a v-if="open.row.store_phone" :href="`tel:${open.row.store_phone}`" class="num text-primary" dir="ltr">{{ open.row.store_phone }}</a></dd></div>
                    <div><dt class="text-muted">{{ t('Driver') }}</dt><dd>{{ open.row.courier ?? '—' }}</dd></div>
                    <div><dt class="text-muted">{{ t('The order') }}</dt><dd><span class="num" dir="ltr">{{ open.row.number }}</span> · <span class="num">{{ money(open.row.total ?? 0) }}</span></dd></div>
                    <div v-if="open.row.lines.length" class="col-span-2"><dt class="text-muted">{{ t('Items') }}</dt><dd>{{ open.row.lines.join('، ') }}</dd></div>
                </dl>
                <template v-if="open.row.state === 'solved'">
                    <p class="rounded-control bg-success/10 px-4 py-3 text-success">{{ open.row.answer }}<template v-if="open.row.amount"> · <span class="num">{{ money(open.row.amount) }}</span></template></p>
                </template>
                <template v-else>
                    <UiInput v-model="reply.answer" :label="t('Your answer to the customer')" :error="reply.errors.answer" maxlength="300" required />
                    <UiInput v-model="reply.amount" type="number" min="0" :label="t('Money off their next order')" :hint="t('They get a code of their own for it, for 60 days. 0 = none.')" :error="reply.errors.amount" />
                </template>
            </form>
            <template #footer>
                <template v-if="open?.type === 'problems' && open.row.state !== 'solved'">
                    <UiButton v-if="open.row.state === 'new'" variant="ghost" class="me-auto" @click="move('admin.market.problems.answer', open.row, 'seen')">{{ t('I am looking at it') }}</UiButton>
                    <UiButton type="submit" form="answer-form" icon="check" data-test="answer" :loading="reply.processing">{{ t('Send the answer') }}</UiButton>
                </template>
            </template>
        </UiModal>

        <!-- one request or profile -->
        <UiModal :model-value="!!open && open.type !== 'problems'" :title="open?.row.name ?? ''" @update:model-value="open = null">
            <dl v-if="open && open.type !== 'problems'" class="grid grid-cols-2 gap-4 text-sm">
                <div><dt class="text-muted">{{ t('Phone') }}</dt><dd><a v-if="open.row.phone" :href="`tel:${open.row.phone}`" class="num font-medium text-primary" dir="ltr">{{ open.row.phone }}</a><span v-else>—</span></dd></div>
                <div><dt class="text-muted">{{ t('City') }}</dt><dd>{{ open.row.city }}</dd></div>
                <div v-if="open.row.age"><dt class="text-muted">{{ t('Age') }}</dt><dd class="num">{{ open.row.age }}</dd></div>
                <template v-if="open.type === 'jobs'">
                    <div><dt class="text-muted">{{ t('Trade') }}</dt><dd>{{ open.row.trade_label }}</dd></div>
                    <div><dt class="text-muted">{{ t('Years of experience') }}</dt><dd class="num">{{ open.row.experience }}</dd></div>
                </template>
                <template v-else-if="open.row.kind === 'driver'">
                    <div><dt class="text-muted">{{ t('Vehicle') }}</dt><dd>{{ vehicles[open.row.vehicle] }}</dd></div>
                    <div><dt class="text-muted">{{ t('Has delivered before') }}</dt><dd>{{ open.row.experienced ? t('Yes') : t('No') }}</dd></div>
                </template>
                <template v-else>
                    <div><dt class="text-muted">{{ t('Store') }}</dt><dd>{{ open.row.business }}</dd></div>
                    <div><dt class="text-muted">{{ t('Kind') }}</dt><dd>{{ kindLabels[open.row.business_kind] }}</dd></div>
                </template>
                <div v-if="open.row.about || open.row.note" class="col-span-2"><dt class="text-muted">{{ t('Notes') }}</dt><dd class="whitespace-pre-line">{{ open.row.about || open.row.note }}</dd></div>
                <template v-if="open.type === 'join' && !open.row.user_id && open.row.state !== 'rejected'">
                    <UiInput v-if="open.row.kind === 'store'" v-model="cut" class="col-span-2" type="number" step="0.5" min="0" max="90" :label="t('Commission (percent of the food)')" :hint="t('You can change it later from the sellers\' page.')" />
                    <p class="col-span-2 rounded-control bg-primary/10 px-4 py-3">{{ open.row.kind === 'driver' ? t('Accepting opens their account and adds them to your drivers.') : t('Accepting opens their account and their store. Customers see it once you approve its menu.') }}</p>
                    <p v-if="acceptError" class="col-span-2 text-danger">{{ acceptError }}</p>
                </template>
                <p v-if="open.type === 'join' && open.row.user_id" class="col-span-2 rounded-control bg-success/10 px-4 py-3 text-success">{{ t('Their account is open.') }} <Link v-if="open.row.store_id" :href="route('admin.market.sellers.index')" class="font-semibold underline">{{ t('Sellers') }}</Link></p>
            </dl>
            <template #footer>
                <template v-if="open?.type === 'join'">
                    <UiButton v-if="open.row.state !== 'rejected' && !open.row.user_id" variant="ghost" class="me-auto" @click="move('admin.market.applications.move', open.row, 'rejected')">{{ t('Refuse') }}</UiButton>
                    <UiButton v-if="open.row.state === 'new'" variant="ghost" icon="phone" @click="move('admin.market.applications.move', open.row, 'contacted')">{{ t('Contacted') }}</UiButton>
                    <UiButton v-if="!open.row.user_id" icon="check" data-test="accept" :loading="accepting" @click="accept(open.row)">{{ t('Accept and open the account') }}</UiButton>
                </template>
                <template v-else-if="open?.type === 'jobs'">
                    <UiButton variant="ghost" icon="trash-2" class="me-auto" @click="destroy('admin.market.workers.destroy', open.row, t('Delete this profile?'))">{{ t('Delete') }}</UiButton>
                    <UiButton v-if="open.row.state !== 'rejected'" variant="ghost" @click="move('admin.market.workers.move', open.row, 'rejected')">{{ t('Refuse') }}</UiButton>
                    <UiButton v-if="open.row.state !== 'approved' || open.row.reports" icon="check" data-test="approve" @click="move('admin.market.workers.move', open.row, 'approved')">{{ t('Approve') }}</UiButton>
                </template>
            </template>
        </UiModal>

        <AccessCode v-model="access" />

        <!-- prize -->
        <UiModal :model-value="!!prize" :title="prize?.id ? prize.label : t('New prize')" @update:model-value="prize = null">
            <form id="prize-form" class="space-y-4" @submit.prevent="save">
                <UiInput v-model="form.label" :label="t('Words on the slice')" :error="form.errors.label" maxlength="40" required />
                <UiSelect v-model="form.kind" :label="t('Gives')" :options="Object.entries(prizeKinds).map(([value, label]) => ({ value, label }))" />
                <div v-if="form.kind === 'code'" class="grid grid-cols-2 gap-4">
                    <UiInput v-model="form.fee" type="number" :label="t('Delivery costs')" :hint="t('0 = free delivery')" :error="form.errors.fee" />
                    <UiInput v-model="form.min_order" type="number" :label="t('Smallest order')" :error="form.errors.min_order" />
                </div>
                <UiInput v-if="form.kind === 'points'" v-model="form.points" type="number" :label="t('Points')" :error="form.errors.points" />
                <div class="grid grid-cols-2 gap-4">
                    <UiInput v-model="form.weight" type="number" :label="t('Weight')" :hint="t('Against the other slices: twice the weight comes twice as often.')" :error="form.errors.weight" />
                    <UiInput v-model="form.sort" type="number" :label="t('Place on the wheel')" :error="form.errors.sort" />
                </div>
                <UiToggle v-model="form.is_active" :label="t('Active')" />
            </form>
            <template #footer>
                <UiButton v-if="prize?.id" variant="ghost" icon="trash-2" class="me-auto" @click="destroy('admin.market.prizes.destroy', prize, t('Delete this prize?'))">{{ t('Delete') }}</UiButton>
                <UiButton type="submit" form="prize-form" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton>
            </template>
        </UiModal>
    </AdminLayout>
</template>
