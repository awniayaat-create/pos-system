<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import { UiButton, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useCan } from '@/Composables/useCan';
import { usePos } from '../store';
import PinModal from './PinModal.vue';

const open = defineModel({ type: Boolean });
const pos = usePos();
const { t } = useTrans();
const { can } = useCan();
const form = ref({ type: 'out', amount: '', reason: '' });
const busy = ref(false);
const error = ref('');
const askPin = ref(false);
let approval = null;
watch(open, (v) => v && ((form.value = { type: 'out', amount: '', reason: '' }), (error.value = ''), (approval = null)));

async function submit() {
    if (!can('pos.cash_move') && !approval) return (askPin.value = true);
    busy.value = true;
    error.value = '';
    try {
        await axios.post(route('pos.sessions.cash-moves', pos.session.id), { ...form.value, approval });
        open.value = false;
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'success', message: t('Cash move recorded.') } }));
        window.posBridge?.openDrawer?.();
    } catch (e) {
        error.value = e.response?.data?.message ?? t('Could not record the cash move.');
    } finally {
        busy.value = false;
    }
}
function approved(data) {
    approval = data.token;
    submit();
}
</script>

<template>
    <UiModal v-model="open" :title="t('Cash in / out')" size="sm">
        <form id="cash-form" class="space-y-4" @submit.prevent="submit">
            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="min-h-touch rounded-control border font-semibold" :class="form.type === 'in' ? 'border-success bg-success/10 text-success' : 'border-line'" @click="form.type = 'in'">{{ t('Cash in') }}</button>
                <button type="button" class="min-h-touch rounded-control border font-semibold" :class="form.type === 'out' ? 'border-danger bg-danger/10 text-danger' : 'border-line'" @click="form.type = 'out'">{{ t('Cash out') }}</button>
            </div>
            <UiInput v-model="form.amount" inputmode="decimal" :label="t('Amount')" required autofocus />
            <UiInput v-model="form.reason" :label="t('Reason')" :placeholder="t('e.g. ice delivery, safe drop')" required />
            <p v-if="error" class="text-sm text-danger">{{ error }}</p>
        </form>
        <template #footer>
            <UiButton variant="secondary" @click="open = false">{{ t('Cancel') }}</UiButton>
            <UiButton type="submit" form="cash-form" :loading="busy">{{ t('Save') }}</UiButton>
        </template>
    </UiModal>
    <PinModal v-model="askPin" permission="pos.cash_move" @done="approved" />
</template>
