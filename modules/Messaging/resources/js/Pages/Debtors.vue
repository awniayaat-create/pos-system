<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import AdminLayout from '@/ui/layouts/AdminLayout.vue';
import { UiBadge, UiButton, UiCard, UiEmptyState, UiPageHeader, UiStatCard, UiTable } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

const props = defineProps({ debtors: Array, total: Number, cloud: Boolean });
const { t } = useTrans();
const { money } = useMoney();
const when = (iso) => (iso ? new Date(iso).toLocaleDateString(document.documentElement.lang || undefined, { dateStyle: 'medium' }) : t('Never'));
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

const busy = ref(null);
async function remind(row, link = false) {
    busy.value = row.id;
    // Open the window first: browsers block windows opened after a wait.
    const win = !props.cloud || link ? window.open('about:blank', '_blank') : null;
    try {
        const { data } = await axios.post(route('admin.messaging.remind', row.id), { link });
        if (data.link && win) win.location = data.link;
        else if (data.link) window.open(data.link, '_blank', 'noopener');
        else win?.close();
        if (data.channel === 'cloud') toast(data.ok ? 'success' : 'error', data.ok ? t('Sent') : data.error);
        router.reload({ only: ['debtors'] });
    } catch (e) {
        win?.close();
        toast('error', e.response?.data?.message ?? e.message);
    } finally {
        busy.value = null;
    }
}
const sendingAll = ref(false);
async function remindAll() {
    sendingAll.value = true;
    try {
        const { data } = await axios.post(route('admin.messaging.remind-all'));
        toast('success', t(':sent reminders sent, :failed failed.', data));
        router.reload({ only: ['debtors'] });
    } catch (e) {
        toast('error', e.response?.data?.message ?? e.message);
    } finally {
        sendingAll.value = false;
    }
}
</script>

<template>
    <Head :title="t('Debt reminders')" />
    <AdminLayout :title="t('Debt reminders')">
        <UiPageHeader :title="t('Debt reminders')" :description="t('Customers who owe money. Send each one their balance and a link to their account statement on WhatsApp.')">
            <UiButton v-if="cloud && debtors.length" icon="send" :loading="sendingAll" @click="remindAll">{{ t('Remind everyone') }}</UiButton>
        </UiPageHeader>
        <div class="mb-6 grid gap-4 sm:grid-cols-2">
            <UiStatCard :label="t('Owed by customers')" :value="money(total)" icon="hand-coins" tone="danger" />
            <UiStatCard :label="t('Customers who owe')" :value="String(debtors.length)" icon="users" tone="info" />
        </div>
        <UiCard :padded="false">
            <UiTable :rows="debtors" :columns="[{ key: 'name', label: t('Customer') }, { key: 'phone', label: t('Phone') }, { key: 'reminded_at', label: t('Last reminder') }, { key: 'balance', label: t('Balance'), align: 'end' }, { key: 'actions', label: '', align: 'end' }]">
                <template #cell-name="{ row }"><span class="font-semibold">{{ row.name }}</span></template>
                <template #cell-phone="{ row }">
                    <span v-if="row.phone" class="num text-muted" dir="ltr">{{ row.phone }}</span>
                    <UiBadge v-if="!row.can_message" tone="warning" class="ms-2">{{ t('No WhatsApp number') }}</UiBadge>
                </template>
                <template #cell-reminded_at="{ row }"><span class="num text-sm text-muted">{{ when(row.reminded_at) }}</span></template>
                <template #cell-balance="{ row }"><span class="num font-semibold text-danger">{{ money(row.balance) }}</span></template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-2">
                        <UiButton size="sm" variant="secondary" icon="message-circle" :disabled="!row.can_message" :loading="busy === row.id" @click="remind(row, !cloud)">{{ cloud ? t('Send') : t('WhatsApp') }}</UiButton>
                        <UiButton v-if="cloud" size="sm" variant="ghost" :disabled="!row.can_message" @click="remind(row, true)">{{ t('Open in WhatsApp') }}</UiButton>
                    </div>
                </template>
                <template #empty><UiEmptyState icon="hand-coins" :title="t('Nobody owes money')" :description="t('Sales on a customer\'s account show here until they are paid.')" /></template>
            </UiTable>
        </UiCard>
    </AdminLayout>
</template>
