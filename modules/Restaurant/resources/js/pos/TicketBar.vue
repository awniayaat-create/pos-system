<script setup>
import { computed, ref } from 'vue';
import { UiIcon } from '@/ui/components';
import { useTrans } from '@/Composables/useTrans';
import { unsentCount } from '../options';
import { isDirty, useRestaurant } from './restaurant';

/** Top of the order panel for a table's bill: name, guests, send to kitchen, and the bill's actions. */
const r = useRestaurant();
const { t } = useTrans();
const menu = ref(false);
const order = computed(() => r.pos?.current);
const ticket = computed(() => order.value?.ticket ?? null);
const unsent = computed(() => (order.value ? unsentCount(order.value.lines) : 0));
const dirty = computed(() => isDirty(order.value));
const act = (fn) => {
    menu.value = false;
    fn();
};
</script>

<template>
    <div v-if="ticket" class="flex items-center gap-2 border-b border-line bg-surface-2 px-3 py-2">
        <button type="button" class="rounded-control p-2 text-muted hover:bg-ink/5" :title="t('Back to tables')" @click="r.showFloor()"><UiIcon name="armchair" :size="18" /></button>
        <div class="min-w-0 flex-1">
            <p class="truncate font-semibold">{{ ticket.name }}</p>
            <div class="flex items-center gap-1 text-xs text-muted">
                <button type="button" class="rounded px-1.5 hover:bg-ink/5" :aria-label="t('Fewer guests')" @click="r.setGuests(ticket.guests - 1)"><UiIcon name="minus" :size="12" /></button>
                <span class="num">{{ ticket.guests }} {{ t('guests') }}</span>
                <button type="button" class="rounded px-1.5 hover:bg-ink/5" :aria-label="t('More guests')" @click="r.setGuests(ticket.guests + 1)"><UiIcon name="plus" :size="12" /></button>
                <span v-if="dirty" class="ms-1 text-warning">· {{ t('Not saved') }}</span>
            </div>
        </div>
        <button
            type="button"
            class="flex h-10 items-center gap-1.5 rounded-control px-3 text-sm font-semibold transition disabled:opacity-50"
            :class="unsent ? 'bg-warning text-white hover:bg-warning/90' : 'bg-surface text-muted'"
            :disabled="r.busy || (!unsent && !dirty)"
            @click="unsent ? r.send() : r.save()"
        >
            <UiIcon :name="unsent ? 'chef-hat' : 'save'" :size="16" />
            <span>{{ unsent ? t('Send') : t('Save') }}</span>
            <span v-if="unsent" class="num rounded-full bg-white/25 px-1.5 text-xs">{{ unsent }}</span>
        </button>
        <div class="relative">
            <button type="button" class="rounded-control p-2 hover:bg-ink/5" :aria-label="t('More')" @click="menu = !menu"><UiIcon name="menu" :size="18" /></button>
            <div v-if="menu" class="absolute end-0 top-11 z-30 w-52 rounded-card border border-line bg-surface p-1 shadow-pop">
                <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-sm hover:bg-ink/5" @click="act(() => r.startMode('move'))"><UiIcon name="move-right" /> {{ t('Move to another table') }}</button>
                <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-sm hover:bg-ink/5" @click="act(() => r.startMode('merge'))"><UiIcon name="arrow-left-right" /> {{ t('Merge with a table') }}</button>
                <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-sm hover:bg-ink/5" :disabled="!order.lines.length" @click="act(() => (r.splitting = true))"><UiIcon name="split" /> {{ t('Split the bill') }}</button>
                <button type="button" class="flex w-full items-center gap-2 rounded-control px-3 py-2 text-sm text-danger hover:bg-danger/10" @click="act(() => r.cancelTicket())"><UiIcon name="trash-2" /> {{ t('Cancel the bill') }}</button>
            </div>
        </div>
    </div>
</template>
