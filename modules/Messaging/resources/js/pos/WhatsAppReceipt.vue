<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import { UiButton, UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { fill, link, normalize } from '../whatsapp';
import { settings } from './state';

/** After a payment: send the receipt as a link on WhatsApp instead of (or with) paper. */
const props = defineProps({ receipt: Object });
const { t } = useTrans();
const { money } = useMoney();
const phone = ref(props.receipt.customer_phone ?? '');
const state = ref(null); // sent | error
const busy = ref(false);
const valid = computed(() => !!normalize(phone.value));

const text = () => fill(settings.value.receipt_text, {
    shop: settings.value.shop,
    number: props.receipt.number,
    total: money(props.receipt.total),
    link: `${settings.value.receipt_base}/${props.receipt.uid}`,
});

async function send() {
    if (!valid.value || busy.value) return;
    state.value = null;
    if (settings.value.cloud && navigator.onLine) {
        busy.value = true;
        try {
            const { data } = await axios.post(route('pos.messaging.receipt'), { uuid: props.receipt.uid, phone: phone.value, number: props.receipt.number, total: props.receipt.total });
            if (data.ok) return (state.value = 'sent');
        } catch {
            // falls back to opening WhatsApp on this device
        } finally {
            busy.value = false;
        }
    }
    window.open(link(phone.value, text()), '_blank', 'noopener');
    state.value = 'opened';
}
</script>

<template>
    <form v-if="receipt.uid" class="flex w-full max-w-md items-center gap-2 rounded-card border border-line bg-surface p-2 shadow-sm" @submit.prevent="send">
        <UiIcon name="message-circle" class="ms-2 text-success" />
        <input v-model="phone" type="tel" dir="ltr" class="num min-w-0 flex-1 border-0 bg-transparent px-2 py-2 text-start outline-none focus:ring-0" :placeholder="t('Customer phone')" @keydown.enter.stop.prevent="send" />
        <span v-if="state === 'sent'" class="text-sm font-medium text-success">{{ t('Sent') }}</span>
        <UiButton type="submit" size="sm" :disabled="!valid" :loading="busy">{{ t('WhatsApp receipt') }}</UiButton>
    </form>
</template>
