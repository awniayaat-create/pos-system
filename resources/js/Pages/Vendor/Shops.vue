<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiIcon, UiInput, UiModal, UiPageHeader, UiPagination, UiSelect, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ shops: Object, filters: Object, counts: Object, plans: Array, canIssue: Boolean });
const { t } = useTrans();

const filter = reactive({ status: props.filters.status, search: props.filters.search });
const apply = () => router.get(route('admin.shops.index'), { status: filter.status || undefined, search: filter.search || undefined }, { preserveState: true });

const statusTone = { new: 'info', contacted: 'warning', active: 'success', rejected: 'neutral' };
const statusLabel = { new: 'New', contacted: 'Contacted', active: 'Active', rejected: 'Rejected' };
const planName = (p) => ({ free: 'Free plan', basic: 'Basic', pro: 'Pro', chain: 'Chain' })[p] ?? p;
const businessName = (b) => ({ shop: 'Shop', market: 'Supermarket', restaurant: 'Restaurant', cafe: 'Café', other: 'Other' })[b] ?? b;
const statusOptions = Object.entries(statusLabel).map(([value, label]) => ({ value, label: t(label) }));

const columns = [
    { key: 'shop', label: t('Shop') },
    { key: 'phone', label: t('WhatsApp number') },
    { key: 'plan', label: t('Plan') },
    { key: 'status', label: t('Status') },
    { key: 'actions', label: '', align: 'end' },
];

const editing = ref(null);
const form = useForm({ status: 'new', notes: '' });
const codeForm = useForm({ plan: 'basic', months: 1, registers: null });
function open(shop) {
    editing.value = shop;
    form.status = shop.status;
    form.notes = shop.notes ?? '';
    codeForm.plan = props.plans.includes(shop.plan) ? shop.plan : 'basic';
    codeForm.months = 1;
    codeForm.registers = null;
}
const save = () => form.put(route('admin.shops.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });
const issue = () =>
    codeForm.post(route('admin.shops.issue', editing.value.id), {
        preserveScroll: true,
        onSuccess: () => (editing.value = props.shops.data.find((s) => s.id === editing.value.id) ?? null),
    });
const copy = (text) => navigator.clipboard?.writeText(text);
</script>

<template>
    <Head :title="t('Shops & sign-ups')" />
    <AdminLayout :title="t('Shops & sign-ups')">
        <UiPageHeader :title="t('Shops & sign-ups')" :description="t('Shops that asked for Nuqta POS on the sign-up page. Call them, then issue their subscription code.')">
            <a :href="route('signup')" target="_blank" class="inline-flex items-center gap-2 rounded-control border border-line bg-surface px-4 py-2 text-sm font-medium hover:bg-surface-2">
                <UiIcon name="store" :size="16" />{{ t('Sign-up page') }}
            </a>
        </UiPageHeader>

        <div class="mb-4 flex flex-wrap items-end gap-3">
            <UiSelect v-model="filter.status" :options="statusOptions" :placeholder="t('All')" class="w-44" @change="apply" />
            <form class="flex gap-2" @submit.prevent="apply">
                <UiInput v-model="filter.search" :placeholder="t('Search')" />
                <UiButton type="submit" variant="secondary" icon="search">{{ t('Search') }}</UiButton>
            </form>
            <div class="ms-auto flex gap-2 text-sm text-muted">
                <span v-for="(label, key) in statusLabel" :key="key">{{ t(label) }}: <span class="num text-ink">{{ counts[key] ?? 0 }}</span></span>
            </div>
        </div>

        <UiCard :padded="false">
            <UiTable row-key="id" :rows="shops.data" :columns="columns">
                <template #cell-shop="{ row }">
                    <p class="font-medium">{{ row.shop }}</p>
                    <p class="text-xs text-muted">{{ row.owner }} · {{ t(businessName(row.business)) }}<template v-if="row.city"> · {{ row.city }}</template> · <span class="num">{{ row.created }}</span></p>
                </template>
                <template #cell-phone="{ row }">
                    <a :href="row.whatsapp" target="_blank" rel="noopener" class="num text-primary hover:underline" dir="ltr">{{ row.phone }}</a>
                </template>
                <template #cell-plan="{ row }">
                    {{ t(planName(row.plan)) }}
                    <span v-if="row.code_until" class="block text-xs text-muted">{{ t('Until') }} <span class="num">{{ row.code_until }}</span></span>
                </template>
                <template #cell-status="{ row }"><UiBadge :tone="statusTone[row.status]">{{ t(statusLabel[row.status]) }}</UiBadge></template>
                <template #cell-actions="{ row }">
                    <UiButton size="sm" variant="secondary" icon="pencil" :data-test="`shop-${row.id}`" @click="open(row)">{{ t('Edit') }}</UiButton>
                </template>
                <template #empty><UiEmptyState icon="store" :title="t('No sign-ups yet')" :description="t('Share the sign-up page link with shops.')" /></template>
            </UiTable>
            <div class="p-4"><UiPagination :links="shops.links" /></div>
        </UiCard>

        <UiModal :model-value="!!editing" :title="editing?.shop" size="lg" @update:model-value="editing = null">
            <div v-if="editing" class="space-y-6">
                <form id="shop-form" class="space-y-3" @submit.prevent="save">
                    <UiSelect v-model="form.status" :label="t('Status')" :options="statusOptions" />
                    <div>
                        <label class="ui-label" for="notes">{{ t('Notes') }}</label>
                        <textarea id="notes" v-model="form.notes" rows="3" class="ui-field" />
                    </div>
                    <div class="flex justify-end"><UiButton type="submit" variant="secondary" :loading="form.processing">{{ t('Save') }}</UiButton></div>
                </form>

                <div class="border-t border-line pt-4">
                    <h3 class="mb-3 font-semibold">{{ t('Subscription code') }}</h3>
                    <p v-if="!canIssue" class="text-sm text-warning">{{ t('Set SUBSCRIPTION_PRIVATE_KEY on this server first.') }}</p>
                    <form v-else class="grid grid-cols-3 items-end gap-3" @submit.prevent="issue">
                        <UiSelect v-model="codeForm.plan" :label="t('Plan')" :options="plans.map((p) => ({ value: p, label: t(planName(p)) }))" />
                        <UiInput v-model="codeForm.months" type="number" min="1" max="36" :label="t('Months')" :error="codeForm.errors.months" />
                        <UiButton type="submit" icon="key-round" :loading="codeForm.processing" data-test="issue">{{ t('Issue code') }}</UiButton>
                    </form>
                    <div v-if="editing.code" class="mt-4 space-y-2">
                        <textarea readonly rows="3" dir="ltr" class="ui-field font-mono text-xs" :value="editing.code" />
                        <div class="flex flex-wrap gap-2">
                            <UiButton size="sm" variant="secondary" icon="copy" @click="copy(editing.code)">{{ t('Copy') }}</UiButton>
                            <a :href="editing.send_code" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-control bg-success px-3 py-1.5 text-sm font-medium text-white">
                                <UiIcon name="message-circle" :size="16" />{{ t('Send on WhatsApp') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </UiModal>
    </AdminLayout>
</template>
