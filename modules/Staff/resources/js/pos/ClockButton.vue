<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { usePage } from '@inertiajs/vue3';
import { UiIcon, UiModal, UiNumpad } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';

/** Clock in / out with the PIN, on the shared cashier screen. */
const { t } = useTrans();
const page = usePage();
const open = ref(false);
const pin = ref('');
const error = ref('');
const busy = ref(false);
watch(open, (v) => v && ((pin.value = ''), (error.value = '')));
const toast = (type, message) => window.dispatchEvent(new CustomEvent('toast', { detail: { type, message } }));

async function submit() {
    if (!pin.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(page.props.attendance.clock_url, { pin: pin.value });
        open.value = false;
        const time = data.entry[data.state === 'in' ? 'clock_in_at' : 'clock_out_at']?.slice(11);
        toast('success', data.state === 'in' ? `${data.user.name}: ${t('clocked in')} ${time}` : `${data.user.name}: ${t('clocked out')} ${time}`);
    } catch (e) {
        error.value = e.response?.data?.errors?.pin?.[0] ?? (e.response ? t('Could not check the PIN.') : t('No connection: try again.'));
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
    <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Clock in / out')" @click="open = true"><UiIcon name="fingerprint" /></button>
    <UiModal v-model="open" :title="t('Clock in / out')" size="sm">
        <form class="space-y-4" @submit.prevent="submit">
            <input v-model="pin" type="password" inputmode="numeric" autocomplete="off" autofocus class="ui-field num text-center text-2xl tracking-[0.5em]" :placeholder="t('PIN')" @keydown.enter.prevent="submit" />
            <p v-if="error" class="text-center text-sm text-danger">{{ error }}</p>
            <UiNumpad :decimals="false" @key="key" />
            <button type="submit" class="min-h-touch w-full rounded-control bg-primary text-lg font-semibold text-primary-fg disabled:opacity-50" :disabled="!pin || busy">{{ t('Confirm') }}</button>
        </form>
    </UiModal>
</template>
