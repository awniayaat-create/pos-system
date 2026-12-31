<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiInput, UiModal, UiPageHeader, UiSelect, UiStatCard, UiTable, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import AccessCode from '../Components/AccessCode.vue';
import ImportFile from '../Components/ImportFile.vue';

/** Outside sellers: what they entered and customers do not see yet, their stores, and what each is owed. */
const props = defineProps({ changes: Array, sellers: Array, others: Array });
const { t } = useTrans();
const { money } = useMoney();

const tab = ref(props.changes.length ? 'changes' : 'sellers');
const tabs = computed(() => [
    { key: 'changes', label: t('Waiting for your approval'), count: props.changes.length },
    { key: 'sellers', label: t('Sellers'), count: props.sellers.length },
]);
const owed = computed(() => props.sellers.reduce((s, x) => s + Math.max(0, x.balance), 0));
const kindLabels = computed(() => ({ restaurant: t('Restaurant'), market: t('Supermarket'), sweets: t('Sweets shop'), cafe: t('Café'), pharmacy: t('Pharmacy'), shop: t('Shop') }));

// ---- approvals, store by store ----
const groups = computed(() => {
    const out = new Map();
    for (const c of props.changes) (out.get(c.store_id) ?? out.set(c.store_id, { id: c.store_id, name: c.store, rows: [] }).get(c.store_id)).rows.push(c);
    return [...out.values()];
});
const fields = computed(() => ({ name: t('Name'), section: t('Section'), description: t('Description'), price: t('Price'), sizes: t('Sizes'), address: t('Address'), place: t('Place on the map'), tags: t('Tags') }));
const say = (key, v) => (v === null || v === undefined || v === '' ? '—' : key === 'price' ? money(v) : key === 'sizes' ? v.map((s) => `${s.name}: ${money(s.price)}`).join('، ') || '—' : Array.isArray(v) ? v.join('، ') : v);
/** Only what differs from what customers see; everything for something new. */
function differences(c) {
    const side = (o) => (o ? { ...o, place: o.lat != null ? `${o.lat}, ${o.lng}` : null } : null);
    const [now, wants] = [side(c.now), side(c.wants)];
    return Object.keys(fields.value)
        .filter((k) => wants[k] !== undefined && !(k === 'price' && wants.sizes?.length) && (say(k, wants[k]) !== '—' || (now?.[k] !== undefined && say(k, now[k]) !== '—')))
        .map((k) => ({ key: k, label: fields.value[k], was: now ? say(k, now[k]) : null, is: say(k, wants[k]) }))
        .filter((d) => d.was === null || d.was !== d.is);
}
const title = (c) => (c.kind === 'store' ? t('Store details') : c.kind === 'section' ? t('Name of a section') : c.now ? c.now.name : c.wants.name);
const busy = ref(false);
function approve(rows) {
    router.post(route('admin.market.sellers.approve'), { changes: rows.map(({ id, rev }) => ({ id, rev })) }, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
const refused = ref(null);
const reason = useForm({ reason: '', rev: 0 });
function refuse(c) {
    refused.value = c;
    reason.clearErrors();
    reason.reason = '';
    reason.rev = c.rev;
}
const sendBack = () => reason.post(route('admin.market.sellers.reject', refused.value.id), { preserveScroll: true, onSuccess: () => (refused.value = null) });
const reasons = computed(() => [t('The photo is not clear'), t('The price is wrong'), t('The name or description needs a change'), t('We cannot sell this item')]);
const big = ref(null);

// ---- one seller ----
const seller = ref(null);
const terms = useForm({ commission: 0, auto_approve: false });
const account = ref(null);
const month = ref('');
const money_ = useForm({ kind: 'payment', amount: '', note: '' });
async function load() {
    account.value = (await axios.get(route('admin.market.sellers.show', seller.value.id), { params: month.value ? { month: month.value } : {} })).data;
    month.value = account.value.month;
}
function look(row) {
    seller.value = row;
    account.value = null;
    month.value = '';
    terms.commission = row.commission;
    terms.auto_approve = row.auto_approve;
    money_.reset();
    money_.clearErrors();
    load();
}
const refresh = () => (seller.value = props.sellers.find((s) => s.id === seller.value?.id) ?? null);
const saveTerms = () => terms.put(route('admin.market.sellers.update', seller.value.id), { preserveScroll: true, onSuccess: refresh });
const record = () => money_.post(route('admin.market.sellers.dues', seller.value.id), { preserveScroll: true, onSuccess: () => (money_.reset(), refresh(), load()) });
const openError = ref('');
const openStore = (row) => router.post(route('admin.market.sellers.open', row.id), {}, { preserveScroll: true, onSuccess: refresh, onError: (e) => (openError.value = Object.values(e)[0]) });
const access = ref(null);
async function newCode(person) {
    if (!confirm(t('Make a new code for :name? Their old code stops working.', { name: person.name }))) return;
    access.value = (await axios.post(route('admin.market.sellers.access', [seller.value.id, person.id]))).data.access;
    seller.value = null;
}
// ---- the store's own Nuqta ----
const link = ref(null);
const copied = ref(false);
const newLink = async (row) => {
    if (row.link && !confirm(t('Make a new link code? The one before stops working.'))) return;
    link.value = { name: row.name, code: (await axios.post(route('admin.market.sellers.link', row.id))).data.code };
    seller.value = null;
    router.reload({ only: ['sellers'] });
};
const copyLink = async () => {
    await navigator.clipboard?.writeText(link.value.code);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
};
const unlink = (row) => confirm(t('Stop the link with this store\'s Nuqta?')) && router.delete(route('admin.market.sellers.unlink', row.id), { preserveScroll: true, onSuccess: refresh });
const file = ref(null);
const kinds = computed(() => ({ sale: t('The order'), payment: t('Paid to the store'), correction: t('Correction') }));

// ---- a store of the app becomes a seller's ----
const adding = ref(false);
const added = useForm({ store: null, commission: 0, auto_approve: false });
const add = () => added.put(route('admin.market.sellers.update', added.store), { preserveScroll: true, onSuccess: () => (adding.value = false) });
</script>

<template>
    <Head :title="t('Sellers')" />
    <AdminLayout :title="t('Sellers')">
        <UiPageHeader :title="t('Sellers')" :description="t('Shops and kitchens fill in their own menu from the partners\' app. Nothing shows to customers before you approve it.')">
            <Link :href="route('admin.market.index')" class="inline-flex h-10 items-center rounded-control border border-line px-4 text-sm font-medium hover:bg-ink/5">{{ t('Back') }}</Link>
            <UiButton v-if="others.length" variant="secondary" icon="plus" @click="adding = true">{{ t('Hand a store to a seller') }}</UiButton>
        </UiPageHeader>

        <div class="ui-stats mb-4 sm:grid-cols-3">
            <UiStatCard :label="t('Waiting for your approval')" :value="String(changes.length)" icon="clock" />
            <UiStatCard :label="t('Want to open')" :value="String(sellers.filter((s) => s.open_requested).length)" icon="store" />
            <UiStatCard :label="t('Owed to sellers')" :value="money(owed)" icon="hand-coins" />
        </div>

        <div class="mb-4 flex gap-2 overflow-x-auto">
            <button v-for="x in tabs" :key="x.key" type="button" class="shrink-0 rounded-control px-4 py-2 text-sm font-medium" :class="tab === x.key ? 'bg-primary text-primary-fg' : 'bg-surface text-muted'" @click="tab = x.key">{{ x.label }} <span v-if="x.count" class="num opacity-70">{{ x.count }}</span></button>
        </div>

        <template v-if="tab === 'changes'">
            <UiCard v-if="!groups.length"><UiEmptyState icon="circle-check" :title="t('Nothing waits for you')" :description="t('New items, prices and photos from sellers show here first.')" /></UiCard>
            <section v-for="g in groups" :key="g.id" class="mb-6">
                <div class="mb-2 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">{{ g.name }} <span class="num text-sm font-normal text-muted">{{ g.rows.length }}</span></h2>
                    <UiButton v-if="g.rows.length > 1" size="sm" variant="secondary" icon="check" :loading="busy" data-test="approve-all" @click="approve(g.rows)">{{ t('Approve all') }}</UiButton>
                </div>
                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <UiCard v-for="c in g.rows" :key="c.id" class="flex flex-col" data-test="change">
                        <div class="flex gap-3">
                            <button v-if="c.wants.image || c.wants.logo || c.wants.cover" type="button" class="shrink-0" :aria-label="t('Photo')" @click="big = c.wants.image ?? c.wants.cover ?? c.wants.logo">
                                <img :src="c.wants.image ?? c.wants.logo ?? c.wants.cover" alt="" class="h-20 w-20 rounded-control object-cover" />
                            </button>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold">{{ title(c) }}</p>
                                <UiBadge :tone="c.now ? 'warning' : 'success'">{{ c.now ? t('An edit') : t('New item') }}</UiBadge>
                                <UiBadge v-if="c.now && (c.wants.image || c.wants.logo || c.wants.cover)" class="ms-1" tone="info">{{ t('New photo') }}</UiBadge>
                                <p class="num mt-1 text-xs text-muted">{{ c.at }}</p>
                            </div>
                        </div>
                        <dl class="mt-3 space-y-1.5 text-sm">
                            <div v-for="d in differences(c)" :key="d.key" class="flex gap-2">
                                <dt class="w-20 shrink-0 text-muted">{{ d.label }}</dt>
                                <dd class="min-w-0"><span v-if="d.was !== null && d.was !== '—'" class="me-2 text-muted line-through">{{ d.was }}</span><span class="font-medium">{{ d.is }}</span></dd>
                            </div>
                        </dl>
                        <div class="mt-4 flex gap-2">
                            <UiButton size="sm" icon="check" :loading="busy" data-test="approve" @click="approve([c])">{{ t('Approve') }}</UiButton>
                            <UiButton size="sm" variant="ghost" data-test="refuse" @click="refuse(c)">{{ t('Send back to the seller') }}</UiButton>
                        </div>
                    </UiCard>
                </div>
            </section>
        </template>

        <UiCard v-else :padded="false">
            <UiTable :rows="sellers" :columns="[{ key: 'name', label: t('Store') }, { key: 'items', label: t('Items') }, { key: 'commission', label: t('Commission') }, { key: 'balance', label: t('Owed to the store') }, { key: 'state', label: t('Status') }]" @row-click="look">
                <template #cell-name="{ row }">
                    <div class="flex items-center gap-3">
                        <img v-if="row.logo" :src="row.logo" alt="" class="h-10 w-10 rounded-control object-cover" />
                        <div><p class="font-medium">{{ row.name }}</p><p class="text-xs text-muted">{{ kindLabels[row.kind] }} · <span class="num" dir="ltr">{{ row.phone }}</span></p></div>
                    </div>
                </template>
                <template #cell-items="{ row }"><span class="num">{{ row.items }}</span> <UiBadge v-if="row.waiting" tone="warning"><span class="num">{{ row.waiting }}</span> {{ t('waiting') }}</UiBadge></template>
                <template #cell-commission="{ row }"><span class="num">{{ row.commission }}%</span></template>
                <template #cell-balance="{ row }"><span class="num" :class="row.balance < 0 ? 'text-danger' : ''">{{ money(row.balance) }}</span></template>
                <template #cell-state="{ row }"><UiBadge :tone="row.is_active ? 'success' : row.open_requested ? 'warning' : 'neutral'">{{ row.is_active ? t('Shown in the app') : row.open_requested ? t('Wants to open') : t('Getting ready') }}</UiBadge></template>
                <template #empty><UiEmptyState icon="store" :title="t('No sellers yet')" :description="t('Accept a shop\'s request to join in App services: its account and store open at once.')" /></template>
            </UiTable>
        </UiCard>

        <!-- one seller -->
        <UiModal :model-value="!!seller" size="xl" :title="seller?.name ?? ''" @update:model-value="seller = null">
            <div v-if="seller" class="space-y-6 text-sm">
                <div v-if="!seller.is_active" class="flex flex-wrap items-center justify-between gap-3 rounded-control bg-warning/10 px-4 py-3">
                    <p>{{ seller.open_requested ? t('The seller finished and wants the store to open.') : t('Customers do not see this store yet.') }} <span v-if="openError" class="text-danger">{{ openError }}</span></p>
                    <UiButton size="sm" icon="store" data-test="open-store" @click="openStore(seller)">{{ t('Open the store') }}</UiButton>
                </div>

                <form class="grid items-end gap-4 sm:grid-cols-3" @submit.prevent="saveTerms">
                    <UiInput v-model="terms.commission" type="number" step="0.5" min="0" max="90" :label="t('Commission (percent of the food)')" :error="terms.errors.commission" />
                    <UiToggle v-model="terms.auto_approve" :label="t('Trusted: changes show without approval')" />
                    <UiButton type="submit" variant="secondary" icon="save" :loading="terms.processing">{{ t('Save') }}</UiButton>
                </form>

                <div class="flex flex-wrap gap-2">
                    <UiButton size="sm" variant="secondary" icon="file-spreadsheet" @click="((file = seller), (seller = null))">{{ t('Menu from Excel') }}</UiButton>
                    <Link :href="route('admin.market.menu', seller.id)" class="inline-flex h-9 items-center rounded-control border border-line px-3 font-medium hover:bg-ink/5">{{ t('Menu in the app') }}</Link>
                    <UiButton v-for="p in seller.people.filter((p) => p.coded)" :key="p.id" size="sm" variant="secondary" icon="key-round" @click="newCode(p)">{{ t('New code for :name', { name: p.name }) }}</UiButton>
                </div>

                <section class="flex flex-wrap items-center gap-3 rounded-control border border-line px-4 py-3" data-test="link">
                    <div class="min-w-0 flex-1 basis-60">
                        <h3 class="font-semibold">{{ t('The store\'s own Nuqta') }} <UiBadge v-if="seller.link" :tone="!seller.link.linked ? 'warning' : seller.link.quiet ? 'danger' : 'success'">{{ !seller.link.linked ? t('Code not used yet') : seller.link.quiet ? t('Not answering') : t('Linked') }}</UiBadge></h3>
                        <p class="text-muted">{{ t('Its menu comes from its tills, and app orders reach its cashier by themselves.') }}</p>
                    </div>
                    <UiButton size="sm" variant="secondary" icon="key-round" data-test="new-link" @click="newLink(seller)">{{ seller.link ? t('New link code') : t('Link its Nuqta') }}</UiButton>
                    <UiButton v-if="seller.link" size="sm" variant="ghost" @click="unlink(seller)">{{ t('Stop the link') }}</UiButton>
                </section>

                <section>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <h3 class="text-base font-semibold">{{ t('The store\'s account') }}</h3>
                        <div class="flex items-center gap-2">
                            <input v-model="month" type="month" class="ui-input h-9 w-auto" :aria-label="t('Month')" @change="load" />
                            <a v-if="account" :href="route('admin.market.sellers.statement', { store: seller.id, month: account.month })" class="font-medium text-primary">Excel</a>
                        </div>
                    </div>
                    <template v-if="account">
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div class="rounded-control bg-ink/5 p-3"><p class="text-muted">{{ t('Sales') }}</p><p class="num text-lg font-semibold">{{ money(account.sales) }}</p></div>
                            <div class="rounded-control bg-ink/5 p-3"><p class="text-muted">{{ t('Your commission') }}</p><p class="num text-lg font-semibold">{{ money(account.commission) }}</p></div>
                            <div class="rounded-control bg-ink/5 p-3"><p class="text-muted">{{ t('Paid to the store') }}</p><p class="num text-lg font-semibold">{{ money(account.paid) }}</p></div>
                            <div class="rounded-control bg-primary/10 p-3 text-primary"><p>{{ account.balance < 0 ? t('The store owes you') : t('You owe the store') }}</p><p class="num text-lg font-semibold">{{ money(Math.abs(account.balance)) }}</p></div>
                        </div>
                        <form class="mt-4 grid items-start gap-3 sm:grid-cols-4" @submit.prevent="record">
                            <UiSelect v-model="money_.kind" :label="t('Write in the account')" :options="[{ value: 'payment', label: t('Paid to the store') }, { value: 'correction', label: t('Correction') }]" />
                            <UiInput v-model="money_.amount" type="number" :label="t('Amount')" :hint="t('Minus when the store pays you')" :error="money_.errors.amount" required />
                            <UiInput v-model="money_.note" :label="t('Notes')" maxlength="200" :error="money_.errors.note" />
                            <UiButton class="sm:mt-6" type="submit" icon="check" :loading="money_.processing" data-test="record">{{ t('Record') }}</UiButton>
                        </form>
                        <ul class="mt-4 max-h-72 divide-y divide-line overflow-y-auto rounded-control border border-line">
                            <li v-for="r in account.rows" :key="r.id" class="flex items-center gap-3 px-4 py-2.5">
                                <div class="min-w-0 flex-1"><p class="font-medium">{{ kinds[r.kind] }} <span class="num text-muted" dir="ltr">{{ r.number }}</span></p><p class="text-xs text-muted"><span class="num">{{ r.at.slice(0, 10) }}</span> {{ r.cash_at_store ? `· ${t('Paid at the store')}` : '' }} {{ r.note ?? '' }}</p></div>
                                <span class="num font-semibold" :class="r.amount < 0 ? 'text-danger' : 'text-success'">{{ money(r.amount) }}</span>
                            </li>
                            <li v-if="!account.rows.length" class="px-4 py-6 text-center text-muted">{{ t('Nothing this month') }}</li>
                        </ul>
                    </template>
                </section>
            </div>
        </UiModal>

        <UiModal :model-value="!!link" :title="t('Link its Nuqta')" :dismissable="false">
            <div v-if="link" class="space-y-3 text-sm">
                <p>{{ t('In the Nuqta of :name open Delivery, then “Sell on Wameed”, and paste this code.', { name: link.name }) }}</p>
                <p class="ui-field h-auto select-all break-all p-3 font-mono text-xs" dir="ltr" data-test="link-code">{{ link.code }}</p>
                <p class="text-muted">{{ t('It does not show again. Send it only to the owner: whoever has it reads the orders of this store.') }}</p>
            </div>
            <template #footer>
                <UiButton variant="ghost" @click="link = null">{{ t('Close') }}</UiButton>
                <UiButton icon="copy" @click="copyLink">{{ copied ? t('Copied') : t('Copy') }}</UiButton>
            </template>
        </UiModal>

        <UiModal :model-value="!!refused" :title="t('Send back to the seller')" @update:model-value="refused = null">
            <form id="refuse-form" class="space-y-3" @submit.prevent="sendBack">
                <div class="flex flex-wrap gap-2"><button v-for="r in reasons" :key="r" type="button" class="rounded-full border border-line px-3 py-1.5 text-sm" @click="reason.reason = r">{{ r }}</button></div>
                <UiInput v-model="reason.reason" :label="t('What should they change?')" :error="reason.errors.reason" maxlength="200" required />
            </form>
            <template #footer><UiButton type="submit" form="refuse-form" icon="undo-2" :loading="reason.processing">{{ t('Send back to the seller') }}</UiButton></template>
        </UiModal>

        <UiModal :model-value="adding" :title="t('Hand a store to a seller')" @update:model-value="adding = false">
            <form id="add-form" class="space-y-4" @submit.prevent="add">
                <p class="text-sm text-muted">{{ t('Its people edit its menu from their phone, and it gets an account with you.') }}</p>
                <UiSelect v-model="added.store" :label="t('Store')" :options="others.map((o) => ({ value: o.id, label: o.name }))" placeholder="—" />
                <p v-if="added.errors.store" class="text-sm text-danger">{{ added.errors.store }}</p>
                <UiInput v-model="added.commission" type="number" step="0.5" min="0" max="90" :label="t('Commission (percent of the food)')" :error="added.errors.commission" />
            </form>
            <template #footer><UiButton type="submit" form="add-form" icon="check" :disabled="!added.store" :loading="added.processing">{{ t('Save') }}</UiButton></template>
        </UiModal>

        <UiModal :model-value="!!big" size="lg" :title="t('Photo')" @update:model-value="big = null"><img v-if="big" :src="big" alt="" class="mx-auto max-h-[70vh] rounded-control" /></UiModal>
        <ImportFile v-model="file" @done="router.reload()" />
        <AccessCode v-model="access" />
    </AdminLayout>
</template>
