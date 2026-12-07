<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { UiButton, UiIcon, UiInput, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { usePos } from '@modules/Orders/resources/js/pos/store';
import { addSerial, isTracked, missing, serials } from '../serials';

/** Asks for the serial / IMEI of each unit of a tracked product: scan it or type it, Enter adds it. */
const pos = usePos();
const { current } = storeToRefs(pos);
const { t } = useTrans();
const value = ref('');
const error = ref('');

const line = computed(() => current.value?.lines.find((l) => l.key === serials.asking) ?? null);
const open = computed({ get: () => !!line.value, set: (v) => !v && (serials.asking = null) });
const lack = computed(() => (line.value ? missing(line.value) : 0));

// A tracked product just added (or its quantity raised): ask straight away.
watch(
    () => current.value?.lines.map((l) => `${l.key}:${l.quantity}`).join('|'),
    (now, before) => {
        if (!current.value || current.value.refund_of || serials.asking) return;
        const known = new Set((before ?? '').split('|'));
        const changed = current.value.lines.find((l) => !known.has(`${l.key}:${l.quantity}`) && isTracked(l) && missing(l) > 0 && parseFloat(l.quantity) > 0);
        if (changed) serials.asking = changed.key;
    },
);
watch(line, () => {
    value.value = '';
    error.value = '';
});

function add() {
    if (!line.value) return;
    if (!addSerial(current.value, line.value, value.value)) {
        error.value = value.value.trim() ? t('This serial is already on the order.') : '';
        return;
    }
    value.value = '';
    error.value = '';
    if (missing(line.value) === 0) serials.asking = null;
}
function remove(s) {
    line.value.serials = line.value.serials.filter((x) => x !== s);
}
</script>

<template>
    <UiModal v-model="open" :title="line?.name ?? ''">
        <form v-if="line" class="space-y-4" @submit.prevent="add">
            <UiInput v-model="value" autofocus dir="ltr" :label="t('Serial or IMEI')" :hint="lack ? `${t('Scan or type it, then Enter.')} (${lack})` : t('Every unit has its serial.')" :error="error" data-test="serial-input" />
            <ul v-if="line.serials?.length" class="divide-y divide-line rounded-control border border-line">
                <li v-for="s in line.serials" :key="s" class="flex items-center gap-2 px-3 py-2">
                    <UiIcon name="scan-line" :size="16" class="text-muted" />
                    <span class="num flex-1" dir="ltr">{{ s }}</span>
                    <button type="button" class="rounded-control p-1 text-muted hover:text-danger" @click="remove(s)"><UiIcon name="x" :size="16" /></button>
                </li>
            </ul>
        </form>
        <template #footer>
            <UiButton variant="secondary" @click="serials.asking = null">{{ lack ? t('Later') : t('Done') }}</UiButton>
            <UiButton icon="plus" :disabled="!value.trim()" @click="add">{{ t('Add') }}</UiButton>
        </template>
    </UiModal>
</template>
