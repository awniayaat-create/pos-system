<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiInput, UiPageHeader, UiStatCard, UiToggle } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

const props = defineProps({ link: Object, state: Object, pending: Number, failing: Array });
const { t } = useTrans();
const when = (iso) => (iso ? new Date(iso).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' }) : t('Never'));

const form = useForm({ url: props.link.url ?? '', token: '', pull_prices: props.link.pull_prices });
function save() {
    form.transform((d) => ({ ...d, url: d.url || null, token: d.token || null })).put(route('admin.branch-sync.update'), { preserveScroll: true, onSuccess: () => form.reset('token') });
}
const connected = computed(() => props.link.url && props.link.has_token);

const running = ref(false);
const result = ref(null);
async function run() {
    running.value = true;
    try {
        result.value = (await axios.post(route('admin.branch-sync.run'))).data;
    } catch (e) {
        result.value = { ok: false, error: e.response?.data?.message ?? e.message };
    } finally {
        running.value = false;
        router.reload({ only: ['state', 'pending', 'failing'] });
    }
}
</script>

<template>
    <Head :title="t('Head office sync')" />
    <AdminLayout :title="t('Head office sync')">
        <UiPageHeader :title="t('Head office sync')" :description="t('This shop sends its sales and stock to head office every 5 minutes and takes its products and prices. Selling never waits for it.')">
            <UiButton v-if="connected" icon="refresh-cw" :loading="running" @click="run">{{ t('Sync now') }}</UiButton>
        </UiPageHeader>

        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <UiStatCard :label="t('Waiting to send')" :value="String(pending)" icon="cloud-upload" :tone="pending ? 'warning' : 'success'" />
            <UiStatCard :label="t('Last sent')" :value="when(state.last_push_at)" icon="send" tone="info" />
            <UiStatCard :label="t('Products taken')" :value="when(state.last_pull_at)" icon="package" tone="info" />
        </div>

        <div v-if="result" class="mb-6 rounded-card border p-4 text-sm" :class="result.ok ? 'border-success/40 bg-success/5' : 'border-danger/40 bg-danger/5'">
            <p v-if="result.ok" class="font-medium text-success">
                {{ t('Done: :sent orders sent, :stock products of stock.', { sent: result.sent, stock: result.stock }) }}
                <span v-if="result.catalog">{{ t('Products: :created new, :updated changed.', result.catalog) }}</span>
            </p>
            <p v-else class="font-medium text-danger">{{ t('Sync failed') }}: <span dir="ltr">{{ result.error }}</span></p>
        </div>
        <div v-else-if="state.error" class="mb-6 rounded-card border border-danger/40 bg-danger/5 p-4 text-sm">
            <p class="font-medium text-danger">{{ t('The last sync failed') }} <span class="num text-xs text-muted">· {{ when(state.failed_at) }}</span></p>
            <p class="mt-1 text-muted" dir="ltr">{{ state.error }}</p>
        </div>

        <UiCard>
            <form class="space-y-4" @submit.prevent="save">
                <div class="flex items-center gap-2">
                    <h2 class="flex-1 font-semibold">{{ t('Head office') }}</h2>
                    <UiBadge :tone="connected ? 'success' : 'neutral'">{{ connected ? t('Connected') : t('Not connected') }}</UiBadge>
                </div>
                <UiInput v-model="form.url" type="url" dir="ltr" :label="t('Head office address')" placeholder="https://hq.example.com" :hint="t('Leave empty to stop sending to head office.')" :error="form.errors.url" />
                <UiInput v-model="form.token" dir="ltr" autocomplete="off" :label="t('Branch token')" :placeholder="link.has_token ? '••••••••' : ''" :hint="link.has_token ? t('Saved. Type a new one only to change it.') : t('From the Branches page at head office.')" :error="form.errors.token" />
                <div>
                    <UiToggle v-model="form.pull_prices" :label="t('Take prices from head office')" />
                    <p class="mt-1 text-sm text-muted">{{ t('Off: products come from head office but this shop keeps its own prices.') }}</p>
                </div>
                <p class="text-sm text-muted">{{ t('Products are matched by their SKU. Products without a SKU stay at this shop only.') }}</p>
                <div class="flex justify-end"><UiButton type="submit" icon="save" :loading="form.processing">{{ t('Save') }}</UiButton></div>
            </form>
        </UiCard>

        <UiCard v-if="failing.length" class="mt-6">
            <h2 class="mb-3 font-semibold">{{ t('Orders not accepted yet') }}</h2>
            <ul class="divide-y divide-line text-sm">
                <li v-for="f in failing" :key="f.number" class="flex items-center gap-3 py-2">
                    <span class="num flex-1" dir="ltr">{{ f.number }}</span>
                    <span class="text-muted" dir="ltr">{{ f.error }}</span>
                    <span class="num text-xs text-muted">× {{ f.attempts }}</span>
                </li>
            </ul>
        </UiCard>
    </AdminLayout>
</template>
