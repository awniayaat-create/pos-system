<script setup>
import { computed, ref } from 'vue';
import { UiBadge, UiButton, UiIcon, UiModal } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { changeStatus, statusTone, useStatusLabels } from '../status';
import { bookings } from './bookings';

/** The cashier's view of today's bookings: who is coming next, and seat them. */
const { t } = useTrans();
const labels = useStatusLabels();
const open = ref(false);
const waiting = computed(() => bookings.today.filter((b) => ['booked', 'confirmed'].includes(b.status)));
async function seat(b) {
    try {
        await changeStatus(b.id, 'seated');
        b.status = 'seated';
    } catch {
        window.dispatchEvent(new CustomEvent('toast', { detail: { type: 'error', message: t('Could not reach the server.') } }));
    }
}
</script>

<template>
    <button type="button" class="relative flex h-10 items-center gap-2 rounded-control px-3 text-sm hover:bg-ink/5" :title="t('Reservations')" data-test="bookings-button" @click="open = true">
        <UiIcon name="calendar-check" :size="18" />
        <span v-if="waiting.length" class="num absolute -top-1 end-0 rounded-full bg-primary px-1.5 text-xs text-primary-fg">{{ waiting.length }}</span>
    </button>
    <UiModal v-model="open" :title="t('Today’s bookings')">
        <div v-for="b in bookings.today" :key="b.id" class="flex items-center gap-3 border-b border-line/60 py-2 last:border-0">
            <span class="num w-12 font-semibold">{{ b.time }}</span>
            <div class="flex-1">
                <p class="font-medium">{{ b.name }} <span class="text-sm text-muted">· {{ b.party_size }}</span></p>
                <p class="text-xs text-muted">{{ b.table ?? t('No table yet') }}<template v-if="b.occasion"> · {{ b.occasion }}</template></p>
            </div>
            <UiBadge :tone="statusTone[b.status]">{{ labels[b.status] }}</UiBadge>
            <UiButton v-if="['booked', 'confirmed'].includes(b.status)" size="sm" icon="armchair" @click="seat(b)">{{ t('Seat') }}</UiButton>
        </div>
        <p v-if="!bookings.today.length" class="py-6 text-center text-muted">{{ t('No bookings today') }}</p>
    </UiModal>
</template>
