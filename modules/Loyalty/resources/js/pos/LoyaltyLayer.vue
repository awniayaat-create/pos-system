<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { UiButton, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';
import { useLoyalty, pointsCover, pointsFor } from './loyalty';

/** Asks for a gift card's code, or how many points to use, before the payment line is added. */
defineProps({ view: String });
defineEmits(['need-approval']);
const loyalty = useLoyalty();
const { t } = useTrans();
const { money } = useMoney();

const code = ref('');
const card = ref(null);
const error = ref('');
const busy = ref(false);
const input = ref(null);

const prompt = computed(() => loyalty.prompt);
const open = computed({ get: () => !!prompt.value, set: (v) => !v && loyalty.close(null) });
watch(prompt, async (p) => {
    code.value = '';
    card.value = null;
    error.value = '';
    if (p?.kind === 'voucher') {
        await nextTick();
        input.value?.$el?.querySelector('input')?.focus();
    }
});

const problems = computed(() => ({ inactive: t('This gift card is switched off.'), expired: t('This gift card has expired.') }));
async function check() {
    if (!code.value.trim() || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        card.value = await loyalty.lookup(code.value);
        if (card.value.problem) error.value = problems.value[card.value.problem] ?? card.value.problem;
        else if (!prompt.value.isRefund && card.value.balance <= 0) error.value = t('This gift card is used up.');
    } catch (e) {
        card.value = null;
        error.value = e.response?.status === 404 ? t('No gift card has this code.') : t('Gift cards need a connection.');
    } finally {
        busy.value = false;
    }
}
const cardAmount = computed(() => (card.value ? (prompt.value.isRefund ? prompt.value.remaining : Math.min(prompt.value.remaining, card.value.balance)) : 0));
function useCard() {
    loyalty.close({ amount: cardAmount.value, reference: card.value.code, label: card.value.code, max: prompt.value.isRefund ? null : card.value.balance });
}

const pointsAmount = computed(() => (prompt.value?.kind === 'points' ? (prompt.value.isRefund ? prompt.value.remaining : pointsCover(prompt.value.have, loyalty.rules, prompt.value.remaining)) : 0));
function usePoints() {
    const pts = pointsFor(pointsAmount.value, loyalty.rules);
    loyalty.close({ amount: pointsAmount.value, reference: 'points', label: `${pts} ${t('pts')}`, max: prompt.value.isRefund ? null : prompt.value.have * loyalty.rules.point_value });
}
</script>

<template>
    <UiModal v-model="open" :title="prompt?.kind === 'voucher' ? t('Gift card') : t('Pay with points')">
        <form v-if="prompt?.kind === 'voucher'" class="space-y-4" @submit.prevent="card && !error ? useCard() : check()">
            <UiInput ref="input" v-model="code" dir="ltr" class="uppercase" :label="t('Card code')" :placeholder="t('Type or scan the code')" autocomplete="off" @input="card = null; error = ''" />
            <div v-if="card && !error" class="rounded-card border border-line bg-surface-2 p-4">
                <div class="flex justify-between text-sm"><span class="text-muted">{{ t('Balance') }}</span><span class="num font-semibold">{{ money(card.balance) }}</span></div>
                <div class="mt-1 flex justify-between text-sm"><span class="text-muted">{{ prompt.isRefund ? t('Back to the card') : t('Paid with the card') }}</span><span class="num font-semibold text-primary">{{ money(cardAmount) }}</span></div>
            </div>
            <p v-if="error" class="text-sm text-danger">{{ error }}</p>
        </form>
        <div v-else-if="prompt?.kind === 'points'" class="space-y-2 rounded-card border border-line bg-surface-2 p-4 text-sm">
            <div class="flex justify-between"><span class="text-muted">{{ t('Points') }}</span><span class="num font-semibold">{{ prompt.have }}</span></div>
            <div class="flex justify-between"><span class="text-muted">{{ t('One point pays') }}</span><span class="num">{{ money(loyalty.rules.point_value) }}</span></div>
            <div class="flex justify-between border-t border-line pt-2 text-base">
                <span>{{ prompt.isRefund ? t('Points given back') : t('Points used') }}</span>
                <span class="num font-semibold text-primary">{{ pointsFor(pointsAmount, loyalty.rules) }} = {{ money(pointsAmount) }}</span>
            </div>
        </div>
        <template #footer>
            <UiButton variant="secondary" @click="loyalty.close(null)">{{ t('Cancel') }}</UiButton>
            <template v-if="prompt?.kind === 'voucher'">
                <UiButton v-if="!card || error" :loading="busy" :disabled="!code.trim()" @click="check">{{ t('Check card') }}</UiButton>
                <UiButton v-else icon="check" @click="useCard">{{ t('Use the card') }}</UiButton>
            </template>
            <UiButton v-else icon="check" :disabled="!pointsAmount" @click="usePoints">{{ t('Use points') }}</UiButton>
        </template>
    </UiModal>
</template>
