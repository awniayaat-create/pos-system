<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { UiButton, UiIcon, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { qrSvg } from '@modules/Receipts/resources/js/qr';
import { GATEWAY_NAMES, useWallets } from './wallets';

/** Paying by wallet: the customer scans the shop's QR (or ZainCash's payment page), the cashier keeps the transfer number. */
defineProps({ view: String });
defineEmits(['need-approval']);
const wallets = useWallets();
const { t } = useTrans();
const { money } = useMoney();

const prompt = computed(() => wallets.prompt);
const gatewayName = computed(() => t(GATEWAY_NAMES[prompt.value?.gateway] ?? ''));
const open = computed({ get: () => !!prompt.value, set: (v) => !v && cancel() });
const reference = ref('');
const error = ref('');
const gateway = ref(null); // { id, url, transaction, status }
const busy = ref(false);
let timer = null;

watch(prompt, (p) => {
    reference.value = '';
    error.value = '';
    gateway.value = null;
    stopPolling();
});

const qr = computed(() => {
    const text = gateway.value?.url ?? prompt.value?.method.merchant_qr;
    return text ? qrSvg(text) : null;
});

async function ask() {
    busy.value = true;
    error.value = '';
    try {
        const data = await wallets.request(prompt.value.gateway, prompt.value.remaining);
        gateway.value = { ...data, status: 'pending' };
        timer = setInterval(poll, 3000);
    } catch (e) {
        error.value = e.response?.data?.message ?? t('No connection: try again.');
    } finally {
        busy.value = false;
    }
}
async function poll() {
    try {
        const s = await wallets.status(gateway.value.id);
        gateway.value.status = s.status;
        if (s.status === 'paid') {
            stopPolling();
            wallets.close({ reference: s.transaction, amount: s.amount, label: `${gatewayName.value} ${s.transaction}` });
        } else if (s.status === 'failed') {
            stopPolling();
            error.value = t('The payment did not go through.');
        }
    } catch {
        // a dropped poll: try again on the next tick
    }
}
function stopPolling() {
    clearInterval(timer);
    timer = null;
}
onBeforeUnmount(stopPolling);

function confirm() {
    const ref_ = reference.value.trim();
    if (prompt.value.method.require_reference && !ref_) return (error.value = t('Type the transfer number from the customer\'s phone.'));
    wallets.close({ reference: ref_ || null });
}
function cancel() {
    stopPolling();
    wallets.close(null);
}
</script>

<template>
    <UiModal v-model="open" :title="prompt?.method.name ?? ''" size="sm">
        <div v-if="prompt" class="space-y-4">
            <p class="text-center text-sm text-muted">{{ prompt.isRefund ? t('Send back') : t('To pay') }} <span class="num block text-2xl font-semibold text-ink">{{ money(prompt.remaining) }}</span></p>

            <div v-if="qr" class="mx-auto w-48 rounded-card border border-line bg-white p-3" v-html="qr" />
            <p v-if="gateway" class="flex items-center justify-center gap-2 text-sm" :class="gateway.status === 'failed' ? 'text-danger' : 'text-muted'">
                <UiIcon :name="gateway.status === 'failed' ? 'circle-alert' : 'hourglass'" :size="16" />
                {{ gateway.status === 'failed' ? t('The payment did not go through.') : t('The customer scans and pays on their phone. This closes by itself when :name confirms.', { name: gatewayName }) }}
            </p>
            <p v-else-if="qr" class="text-center text-sm text-muted">{{ t('The customer scans the code and sends the amount.') }}</p>

            <UiButton v-if="prompt.gateway && !gateway" icon="qr-code" class="w-full" :loading="busy" @click="ask">{{ t('Ask :name for the payment', { name: gatewayName }) }}</UiButton>

            <UiInput v-if="!gateway" v-model="reference" dir="ltr" :label="prompt.method.require_reference ? t('Transfer number') : t('Transfer number (optional)')" :placeholder="t('From the customer\'s phone')" @keydown.enter.prevent="confirm" />
            <p v-if="error" class="text-sm text-danger">{{ error }}</p>
        </div>
        <template #footer>
            <UiButton variant="ghost" @click="cancel">{{ t('Back') }}</UiButton>
            <UiButton v-if="!gateway" icon="check" @click="confirm">{{ t('Received') }}</UiButton>
        </template>
    </UiModal>
</template>
