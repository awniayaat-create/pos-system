<script setup>
import { computed } from 'vue';
import { useTrans } from '@/Composables/useTrans';
import { useMoney } from '@/Composables/useMoney';

/**
 * A floor's tables on a 24 × 16 grid, coloured by their bill: free, taken,
 * food ready, or items not sent to the kitchen yet. Used by the cashier and the waiter app.
 */
const props = defineProps({ tables: Array, tickets: { type: Object, default: () => ({}) }, now: Number, compact: Boolean });
defineEmits(['tap']);
const { t } = useTrans();
const { money } = useMoney();

const minutes = (iso) => Math.max(0, Math.round(((props.now ?? Date.now()) - new Date(iso).getTime()) / 60000));
const state = (table) => {
    const open = props.tickets[table.id] ?? [];
    if (!open.length) return 'free';
    if (open.some((x) => x.ready)) return 'ready';
    if (open.some((x) => x.unsent)) return 'unsent';
    return 'taken';
};
const styles = {
    free: 'border-line bg-surface hover:border-primary',
    taken: 'border-primary bg-primary/10',
    unsent: 'border-warning bg-warning/10',
    ready: 'border-success bg-success/15 ring-2 ring-success/40',
};
const legend = computed(() => [
    ['free', t('Free')], ['taken', t('Taken')], ['unsent', t('Not sent')], ['ready', t('Food ready')],
]);
</script>

<template>
    <div>
        <div class="relative w-full overflow-hidden rounded-card border border-line bg-surface-2" style="aspect-ratio: 24 / 16">
            <button
                v-for="table in tables"
                :key="table.id"
                type="button"
                class="absolute flex flex-col items-center justify-center border-2 p-1 text-center transition"
                :class="[styles[state(table)], table.shape === 'round' ? 'rounded-full' : 'rounded-card']"
                :style="{ insetInlineStart: `${(table.x / 24) * 100}%`, top: `${(table.y / 16) * 100}%`, width: `${(table.w / 24) * 100}%`, height: `${(table.h / 16) * 100}%` }"
                @click="$emit('tap', table)"
            >
                <span class="font-semibold leading-tight" :class="compact ? 'text-sm' : 'text-base'">{{ table.name }}</span>
                <template v-if="tickets[table.id]?.length">
                    <span class="num text-xs font-medium">{{ money(tickets[table.id].reduce((s, x) => s + x.total, 0)) }}</span>
                    <span v-if="!compact" class="num text-[11px] text-muted">{{ minutes(tickets[table.id][0].opened_at) }} {{ t('min') }}<template v-if="tickets[table.id].length > 1"> · ×{{ tickets[table.id].length }}</template></span>
                </template>
                <span v-else-if="!compact" class="num text-[11px] text-muted">{{ table.seats }} {{ t('seats') }}</span>
            </button>
        </div>
        <div class="mt-2 flex flex-wrap gap-3 text-xs text-muted">
            <span v-for="[key, label] in legend" :key="key" class="flex items-center gap-1.5"><span class="h-3 w-3 rounded border-2" :class="styles[key]" />{{ label }}</span>
        </div>
    </div>
</template>
