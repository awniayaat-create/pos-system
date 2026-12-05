<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { UiModal, UiNumpad } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

// Asks for a PIN. mode "approve": a manager approves `permission`; mode "cashier": switch the cashier.
const open = defineModel({ type: Boolean });
const props = defineProps({ mode: { type: String, default: 'approve' }, permission: String, title: String });
const emit = defineEmits(['done']);
const { t } = useTrans();
const pin = ref('');
const error = ref('');
const busy = ref(false);
watch(open, (v) => v && ((pin.value = ''), (error.value = '')));

async function submit() {
    if (!pin.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const url = props.mode === 'cashier' ? route('pos.pin.cashier') : route('pos.pin.approve');
        const { data } = await axios.post(url, { pin: pin.value, permission: props.permission });
        open.value = false;
        emit('done', data);
    } catch (e) {
        error.value = e.response?.data?.errors?.pin?.[0] ?? t('Could not check the PIN.');
        pin.value = '';
    } finally {
        busy.value = false;
    }
}
function key(k) {
    if (k === 'back') pin.value = pin.value.slice(0, -1);
    else if (/\d/.test(k) && pin.value.length < 8) pin.value += k;
}
</script>

<template>
    <UiModal v-model="open" :title="title ?? (mode === 'cashier' ? t('Switch cashier') : t('Manager approval'))" size="sm">
        <form class="space-y-4" @submit.prevent="submit">
            <input v-model="pin" type="password" inputmode="numeric" autocomplete="off" autofocus class="ui-field num text-center text-2xl tracking-[0.5em]" :placeholder="t('PIN')" @keydown.enter.prevent="submit" />
            <p v-if="error" class="text-center text-sm text-danger">{{ error }}</p>
            <UiNumpad :decimals="false" @key="key" />
            <button type="submit" class="min-h-touch w-full rounded-control bg-primary text-lg font-semibold text-primary-fg disabled:opacity-50" :disabled="!pin || busy">{{ t('Confirm') }}</button>
        </form>
    </UiModal>
</template>
