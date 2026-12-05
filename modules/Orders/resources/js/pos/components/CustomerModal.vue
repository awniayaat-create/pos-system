<script setup>
import { computed, ref, watch } from 'vue';
import { UiButton, UiIcon, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useCan } from '@/Composables/useCan';
import { usePos } from '../store';

const open = defineModel({ type: Boolean });
const pos = usePos();
const { t } = useTrans();
const { money } = useMoney();
const { can } = useCan();

const view = ref('list'); // list | new | pay
const search = ref('');
const name = ref('');
const phone = ref('');
const payFor = ref(null);
const payAmount = ref('');
const payMethod = ref(null);
const busy = ref(false);
const error = ref('');

const results = computed(() => pos.searchCustomers(search.value));
const payMethods = computed(() => pos.paymentMethods.filter((m) => m.type !== 'credit'));

watch(open, (v) => {
    if (!v) return;
    view.value = 'list';
    search.value = '';
    error.value = '';
});

function choose(customer) {
    pos.setCustomer(customer);
    open.value = false;
}
function startNew() {
    name.value = search.value;
    phone.value = '';
    view.value = 'new';
}
async function create() {
    busy.value = true;
    error.value = '';
    try {
        choose(await pos.createCustomer(name.value, phone.value));
    } catch (e) {
        error.value = e.response?.data?.message ?? t('Adding a customer needs the server. Check the connection.');
    } finally {
        busy.value = false;
    }
}
function startPay(customer) {
    payFor.value = customer;
    payAmount.value = customer.balance > 0 ? String(customer.balance / 10 ** (pos.settings.currency?.decimals ?? 0)) : '';
    payMethod.value = payMethods.value.find((m) => m.type === 'cash')?.id ?? payMethods.value[0]?.id;
    error.value = '';
    view.value = 'pay';
}
async function receive() {
    busy.value = true;
    error.value = '';
    try {
        const updated = await pos.receivePayment(payFor.value, payAmount.value, payMethod.value);
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message: `${t('Payment recorded.')} ${t('Balance')}: ${money(updated.balance)}` } }));
        view.value = 'list';
    } catch (e) {
        error.value = e.response?.data?.message ?? t('Receiving a payment needs the server. Check the connection.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal v-model="open" :title="view === 'new' ? t('New customer') : view === 'pay' ? `${t('Receive payment')} · ${payFor?.name}` : t('Customer')" size="lg">
        <div v-if="view === 'list'" class="space-y-3">
            <div class="flex gap-2">
                <UiInput v-model="search" type="search" :placeholder="t('Search name or phone')" class="flex-1" autofocus />
                <UiButton v-if="can('customers.edit')" variant="secondary" icon="user-plus" @click="startNew">{{ t('New') }}</UiButton>
            </div>
            <div v-if="pos.current?.customer" class="flex items-center justify-between rounded-control bg-primary/10 px-3 py-2 text-sm">
                <span>{{ t('This order') }}: <b>{{ pos.current.customer.name }}</b></span>
                <button type="button" class="text-danger hover:underline" @click="choose(null)">{{ t('Remove') }}</button>
            </div>
            <ul class="max-h-96 divide-y divide-line overflow-y-auto rounded-control border border-line">
                <li v-for="c in results" :key="c.id" class="flex items-center gap-3 px-3 py-2 hover:bg-ink/5">
                    <button type="button" class="min-h-touch flex-1 text-start" @click="choose(c)">
                        <p class="font-medium">{{ c.name }}</p>
                        <p class="num text-xs text-muted" dir="ltr">{{ c.phone }}</p>
                    </button>
                    <span v-if="c.balance" class="num text-sm" :class="c.balance > 0 ? 'text-danger' : 'text-success'">{{ money(c.balance) }}</span>
                    <UiButton v-if="c.balance > 0 && can('customers.collect')" size="sm" variant="secondary" icon="hand-coins" @click="startPay(c)">{{ t('Pay') }}</UiButton>
                </li>
                <li v-if="!results.length" class="px-3 py-6 text-center text-sm text-muted">{{ t('No customer found') }}</li>
            </ul>
        </div>

        <form v-else-if="view === 'new'" id="pos-customer-form" class="space-y-4" @submit.prevent="create">
            <UiInput v-model="name" :label="t('Name')" required autofocus />
            <UiInput v-model="phone" :label="t('Phone')" inputmode="tel" dir="ltr" />
        </form>

        <form v-else id="pos-pay-form" class="space-y-4" @submit.prevent="receive">
            <p class="text-sm text-muted">{{ t('Owes') }} <span class="num font-semibold text-danger">{{ money(payFor.balance) }}</span></p>
            <UiInput v-model="payAmount" inputmode="decimal" :label="t('Amount')" required autofocus />
            <div class="flex flex-wrap gap-2">
                <button v-for="m in payMethods" :key="m.id" type="button" class="min-h-touch rounded-control border px-4" :class="payMethod === m.id ? 'border-primary bg-primary/10 text-primary' : 'border-line'" @click="payMethod = m.id">{{ m.name }}</button>
            </div>
        </form>

        <p v-if="error" class="mt-3 text-sm text-danger"><UiIcon name="circle-alert" :size="14" class="inline" /> {{ error }}</p>

        <template #footer>
            <UiButton v-if="view !== 'list'" variant="secondary" @click="view = 'list'">{{ t('Back') }}</UiButton>
            <UiButton v-else variant="secondary" @click="open = false">{{ t('Close') }}</UiButton>
            <UiButton v-if="view === 'new'" type="submit" form="pos-customer-form" :loading="busy">{{ t('Save') }}</UiButton>
            <UiButton v-if="view === 'pay'" type="submit" form="pos-pay-form" :loading="busy" icon="check">{{ t('Receive') }}</UiButton>
        </template>
    </UiModal>
</template>
